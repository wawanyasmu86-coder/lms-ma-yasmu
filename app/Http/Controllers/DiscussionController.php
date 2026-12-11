<?php

namespace App\Http\Controllers;

use App\Models\{ChatPresence, Classroom, LearningModule, Material, MessageAttachment, TeacherMessage, User};
use App\Services\{ChatAttachmentStore, MessageReceiptService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DiscussionController
{
    public function __construct(
        private readonly ChatAttachmentStore $attachments,
        private readonly MessageReceiptService $receipts,
    ) {}

    private function classes(User $user)
    {
        return Classroom::query()->when($user->role !== 'admin',fn ($query)=>$query->where('teacher_id',$user->id));
    }

    private function messages(User $user)
    {
        return TeacherMessage::whereIn('classroom_id',$this->classes($user)->select('id'));
    }

    public function unread(Request $request)
    {
        $user = $request->user();
        $incoming = $this->messages($user)->where('sender_id','!=',$user->id)->whereNull('moderated_at')
            ->whereNotExists(fn ($q)=>$q->selectRaw('1')->from('message_reads')->whereColumn('message_reads.message_id','messages.id')
                ->where('message_reads.user_id',$user->id))->latest('messages.created_at')->limit(100)->get();
        $this->receipts->markDelivered((int) $user->id,$incoming);
        $count = $this->messages($user)->where('sender_id','!=',$user->id)->whereNull('moderated_at')
            ->whereNotExists(fn ($q)=>$q->selectRaw('1')->from('message_reads')->whereColumn('message_reads.message_id','messages.id')
                ->where('message_reads.user_id',$user->id))->count();
        return response()->json(['unread'=>$count])->header('Cache-Control','private, no-store');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = $this->messages($user)->with(['sender:id,name,role','attachments','reply.sender:id,name'])
            ->when($request->filled('classroom_id'),fn ($q)=>$q->where('classroom_id',$request->integer('classroom_id')))
            ->when($request->filled('search'),function ($q) use ($request) {
                $term = '%'.str_replace(['%','_'],['\\%','\\_'],trim($request->string('search')->toString())).'%';
                $q->where(fn ($nested)=>$nested->where('title','like',$term)->orWhere('body','like',$term));
            });
        $before = $request->query('before');
        $hasMore = false;
        if ($before) {
            $cursor = $this->messages($user)->whereKey($before)->value('created_at');
            abort_unless($cursor,404);
            $items = $query->whereNull('messages.pinned_at')->where('messages.created_at','<',$cursor)
                ->latest('messages.created_at')->limit(51)->get();
            $hasMore = $items->count() > 50;
            $items = $items->take(50)->values();
        } else {
            $pinned = (clone $query)->whereNotNull('messages.pinned_at')->latest('messages.pinned_at')->limit(30)->get();
            $normal = (clone $query)->whereNull('messages.pinned_at')->latest('messages.created_at')->limit(51)->get();
            $hasMore = $normal->count() > 50;
            $items = $pinned->concat($normal->take(50))->values();
        }
        $classIds = $this->classes($user)->select('id');
        $this->receipts->markRead((int) $user->id, $items);
        $unread = $this->messages($user)->where('sender_id','!=',$user->id)->whereNull('moderated_at')
            ->whereNotExists(fn ($q)=>$q->selectRaw('1')->from('message_reads')->whereColumn('message_reads.message_id','messages.id')
                ->where('message_reads.user_id',$user->id))->count();
        $studentIds = DB::table('students')->whereIn('classroom_id',$classIds)->select('user_id');
        $online = DB::table('chat_presence')->whereIn('user_id',$studentIds)->where('seen_at','>=',now()->subMinute())->count();
        $typing = DB::table('chat_presence')->whereIn('user_id',$studentIds)->where('typing_until','>=',now())
            ->where('room_key','student-'.$request->integer('classroom_id'))->count();
        $this->receipts->decorateOutgoing($items, (int) $user->id);
        return response()->json(['messages'=>$items,'has_more'=>$hasMore,'unread'=>$unread,'students_online'=>$online,'students_typing'=>$typing,
            'generated_at'=>now()->toIso8601String()])->header('Cache-Control','private, no-store');
    }

    public function send(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'classroom_id'=>'required|integer','scope'=>'required|in:private,class,material',
            'student_id'=>'nullable|integer','material_id'=>'nullable|uuid','reply_to'=>'nullable|uuid',
            'title'=>'nullable|string|max:150','body'=>'nullable|string|max:5000',
            'attachments'=>'nullable|array|max:3','attachments.*'=>'file|max:5120|mimes:jpg,jpeg,png,webp,pdf,doc,docx',
        ]);
        $class = $this->classes($user)->findOrFail($data['classroom_id']);
        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '' && empty($data['attachments'])) throw ValidationException::withMessages(['body'=>'Tulis pesan atau tambahkan lampiran.']);
        $studentId = null;
        if ($data['scope'] === 'private') {
            $studentId = DB::table('students')->where('id',$data['student_id'] ?? 0)
                ->where('classroom_id',$class->id)->value('id');
            if (!$studentId) throw ValidationException::withMessages(['student_id'=>'Pilih siswa dari kelas yang dipilih.']);
        }
        $material = null;
        if ($data['scope'] === 'material') {
            $material = Material::whereKey($data['material_id'] ?? '')->whereIn('module_id',
                LearningModule::where('grade',$class->grade)->when($user->role!=='admin',fn ($q)=>$q
                    ->where(fn ($inner)=>$inner->where('teacher_id',$user->id)->orWhereNull('teacher_id')))->select('id'))->first();
            if (!$material) throw ValidationException::withMessages(['material_id'=>'Pilih materi yang sesuai dengan kelas.']);
        }
        $reply = null;
        if (!empty($data['reply_to'])) $reply = $this->messages($user)->where('classroom_id',$class->id)->findOrFail($data['reply_to']);
        $title = trim((string) ($data['title'] ?? '')) ?: ($reply ? 'Balasan · '.Str::limit($reply->title,120) :
            ($material ? 'Diskusi · '.$material->title : ($studentId ? 'Bimbingan pribadi' : 'Diskusi kelas')));
        $message = DB::transaction(function () use ($user,$class,$data,$studentId,$material,$reply,$title,$body,$request) {
            $message = TeacherMessage::create(['id'=>(string) Str::uuid(),'sender_id'=>$user->id,
                'classroom_id'=>$class->id,'student_id'=>$studentId,'reply_to'=>$reply?->id,
                'kind'=>$reply ? 'tanggapan' : ($studentId ? 'bimbingan' : 'pengumuman'),
                'title'=>$title,'body'=>$body,'scope'=>$data['scope'],'material_id'=>$material?->id]);
            $this->attachments->store($message,$request->file('attachments',[]));
            return $message;
        },3);
        return response()->json($message->load(['sender:id,name,role','attachments']),201);
    }

    public function read(Request $request, string $id)
    {
        $message = $this->messages($request->user())->findOrFail($id);
        $this->receipts->markRead((int) $request->user()->id, collect([$message]));
        return response()->noContent();
    }

    public function unreadMessage(Request $request, string $id)
    {
        $message = $this->messages($request->user())->findOrFail($id);
        abort_unless((int) $message->sender_id !== (int) $request->user()->id, 422);
        DB::table('message_reads')->where('user_id',$request->user()->id)->where('message_id',$message->id)->delete();
        return response()->noContent();
    }

    public function info(Request $request, string $id)
    {
        $message = $this->messages($request->user())->findOrFail($id);
        return response()->json($this->receipts->info($message, (int) $request->user()->id))
            ->header('Cache-Control','private, no-store');
    }

    public function delete(Request $request, string $id)
    {
        $message = $this->messages($request->user())->with('attachments')->findOrFail($id);
        abort_unless((int) $message->sender_id === (int) $request->user()->id, 403);
        foreach ($message->attachments as $attachment) {
            $path = storage_path('app/'.$attachment->path);
            if (is_file($path)) @unlink($path);
        }
        $message->delete();
        return response()->noContent();
    }

    public function pin(Request $request, string $id)
    {
        $message = $this->messages($request->user())->findOrFail($id);
        $message->update(['pinned_at'=>$message->pinned_at ? null : now()]);
        return response()->json(['pinned'=>(bool) $message->pinned_at]);
    }

    public function moderate(Request $request, string $id)
    {
        $user = $request->user();
        $message = $this->messages($user)->findOrFail($id);
        $hidden = !$message->moderated_at;
        $message->update(['moderated_at'=>$hidden ? now() : null,'moderated_by'=>$hidden ? $user->id : null]);
        return response()->json(['moderated'=>$hidden]);
    }

    public function presence(Request $request)
    {
        $data = $request->validate(['typing'=>'nullable|boolean','room_key'=>'nullable|string|max:100']);
        ChatPresence::updateOrCreate(['user_id'=>$request->user()->id],[
            'seen_at'=>now(),'typing_until'=>($data['typing'] ?? false) ? now()->addSeconds(8) : null,
            'room_key'=>$data['room_key'] ?? null,
        ]);
        return response()->noContent();
    }

    public function attachment(Request $request, string $id)
    {
        $attachment = MessageAttachment::with('message')->findOrFail($id);
        abort_unless($this->messages($request->user())->whereKey($attachment->message_id)->exists(),404);
        $path = storage_path('app/'.$attachment->path);
        abort_unless(is_file($path),404);
        $inline = str_starts_with($attachment->mime,'image/') || $attachment->mime==='application/pdf';
        return response()->file($path,['Content-Type'=>$attachment->mime,
            'Content-Disposition'=>($inline?'inline':'attachment').'; filename="'.addcslashes($attachment->name,'"\\').'"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
