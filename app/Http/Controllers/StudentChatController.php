<?php

namespace App\Http\Controllers;

use App\Models\{ChatPresence, MessageAttachment, TeacherMessage};
use App\Services\{ChatAttachmentStore, MessageReceiptService, StudentCatalog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StudentChatController
{
    public function __construct(
        private readonly StudentWeb $web,
        private readonly StudentCatalog $catalog,
        private readonly ChatAttachmentStore $attachments,
        private readonly MessageReceiptService $receipts,
    ) {}

    public function index(Request $request)
    {
        $student = $this->web->student($request);
        $base = $this->visible($student)->with(['sender:id,name,role','attachments','reply.sender:id,name']);
        $pinned = (clone $base)->whereNotNull('messages.pinned_at')->latest('messages.pinned_at')->limit(30)->get();
        $normal = (clone $base)->whereNull('messages.pinned_at')->latest('messages.created_at')->limit(51)->get();
        $hasMore = $normal->count() > 50;
        $messages = $pinned->concat($normal->take(50))->values();
        $this->receipts->markRead((int) $student->user_id,$messages);
        $this->receipts->decorateOutgoing($messages,(int) $student->user_id);
        $messages = $messages->whereNotNull('pinned_at')->values()
            ->concat($messages->whereNull('pinned_at')->reverse()->values())->values();
        $this->presence($student->user_id,null,false);
        return $this->web->page(['screen'=>'chat','student'=>$student,'chatMessages'=>$messages,
            'chatHasMore'=>$hasMore,
            'chatMaterials'=>$this->catalog->materials($student)->orderBy('chapter')->get(['id','title'])]);
    }

    public function older(Request $request)
    {
        $student = $this->web->student($request);
        $data = $request->validate(['before'=>'required|uuid']);
        $base = $this->visible($student);
        $cursor = (clone $base)->whereKey($data['before'])->value('created_at');
        abort_unless($cursor,404);
        $messages = (clone $base)->with(['sender:id,name,role','attachments','reply.sender:id,name'])
            ->whereNull('messages.pinned_at')->where('messages.created_at','<',$cursor)
            ->latest('messages.created_at')->limit(51)->get();
        $hasMore = $messages->count() > 50;
        $messages = $messages->take(50)->values();
        $this->receipts->markRead((int) $student->user_id,$messages);
        $this->receipts->decorateOutgoing($messages,(int) $student->user_id);
        return response()->json(['messages'=>$messages,'has_more'=>$hasMore])
            ->header('Cache-Control','private, no-store');
    }

    public function send(Request $request)
    {
        $student = $this->web->student($request);
        $data = $request->validate([
            'scope'=>'required|in:private,class,material','material_id'=>'nullable|uuid','reply_to'=>'nullable|uuid',
            'title'=>'nullable|string|max:150','body'=>'nullable|string|max:5000',
            'attachments'=>'nullable|array|max:3','attachments.*'=>'file|max:5120|mimes:jpg,jpeg,png,webp,pdf,doc,docx',
        ]);
        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '' && empty($data['attachments'])) {
            throw ValidationException::withMessages(['body'=>'Tulis pesan atau tambahkan lampiran.']);
        }
        $material = null;
        if ($data['scope'] === 'material') $material = $this->catalog->materials($student)->findOrFail($data['material_id'] ?? '');
        $reply = null;
        if (!empty($data['reply_to'])) $reply = $this->visible($student)->findOrFail($data['reply_to']);
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') $title = $reply ? 'Balasan · '.Str::limit($reply->title,120) : ($material ? 'Diskusi · '.$material->title : 'Diskusi kelas');
        $message = DB::transaction(function () use ($student,$data,$material,$reply,$title,$body,$request) {
            $message = TeacherMessage::create(['id'=>(string) Str::uuid(),'sender_id'=>$student->user_id,
                'classroom_id'=>$student->classroom_id,'student_id'=>$data['scope']==='private' ? $student->id : null,
                'reply_to'=>$reply?->id,'kind'=>$reply ? 'tanggapan' : 'pertanyaan','title'=>$title,'body'=>$body,
                'scope'=>$data['scope'],'material_id'=>$material?->id]);
            $this->attachments->store($message,$request->file('attachments',[]));
            return $message;
        },3);
        return redirect()->route('student.chat')->with('success','Pesan terkirim ke ruang diskusi.');
    }

    public function poll(Request $request)
    {
        $student = $this->web->student($request);
        $messageCount = $this->visible($student)->count();
        $latestMessageId = $this->visible($student)->latest('messages.created_at')->value('messages.id');
        $outgoing = $this->visible($student)->where('sender_id',$student->user_id)->latest()->limit(100)->get();
        $this->receipts->decorateOutgoing($outgoing,(int) $student->user_id);
        $unread = $this->visible($student)->where('messages.sender_id','!=',$student->user_id)
            ->whereNotExists(fn ($q)=>$q->selectRaw('1')->from('message_reads')->whereColumn('message_reads.message_id','messages.id')
                ->where('message_reads.user_id',$student->user_id))->count();
        $this->presence($student->user_id,$request->input('typing') ? 'student-'.$student->classroom_id : null,(bool) $request->input('typing'));
        $memberIds = DB::table('students')->where('classroom_id',$student->classroom_id)->pluck('user_id');
        $memberIds->push(DB::table('classrooms')->where('id',$student->classroom_id)->value('teacher_id'));
        $membersOnline = DB::table('chat_presence')->whereIn('user_id',$memberIds)->where('seen_at','>=',now()->subMinute())->count();
        return response()->json(['messages_count'=>$messageCount,'latest_id'=>$latestMessageId,'unread'=>$unread,'members_online'=>$membersOnline,
            'receipts'=>$outgoing->map(fn ($message)=>['id'=>$message->id,'status'=>$message->receipt['status'] ?? 'sent'])->values(),
            'teacher_online'=>DB::table('chat_presence')->whereIn('user_id',DB::table('classrooms')->where('id',$student->classroom_id)->select('teacher_id'))
                ->where('seen_at','>=',now()->subMinute())->exists()])->header('Cache-Control','private, no-store');
    }

    public function messageInfo(Request $request, string $id)
    {
        $student = $this->web->student($request);
        $message = $this->visible($student)->findOrFail($id);
        return response()->json($this->receipts->info($message,(int) $student->user_id))
            ->header('Cache-Control','private, no-store');
    }

    public function markUnread(Request $request, string $id)
    {
        $student = $this->web->student($request);
        $message = $this->visible($student)->findOrFail($id);
        abort_unless((int) $message->sender_id !== (int) $student->user_id, 422);
        DB::table('message_reads')->where('user_id',$student->user_id)->where('message_id',$message->id)->delete();
        return response()->noContent();
    }

    public function delete(Request $request, string $id)
    {
        $student = $this->web->student($request);
        $message = $this->visible($student)->with('attachments')->findOrFail($id);
        abort_unless((int) $message->sender_id === (int) $student->user_id, 403);
        foreach ($message->attachments as $attachment) {
            $path = storage_path('app/'.$attachment->path);
            if (is_file($path)) @unlink($path);
        }
        $message->delete();
        return response()->noContent();
    }

    public function attachment(Request $request, string $id)
    {
        $student = $this->web->student($request);
        $attachment = MessageAttachment::with('message')->findOrFail($id);
        abort_unless($this->visible($student)->whereKey($attachment->message_id)->exists(),404);
        $path = storage_path('app/'.$attachment->path);
        abort_unless(is_file($path),404);
        $inline = str_starts_with($attachment->mime,'image/') || $attachment->mime==='application/pdf';
        return response()->file($path,['Content-Type'=>$attachment->mime,
            'Content-Disposition'=>($inline?'inline':'attachment').'; filename="'.addcslashes($attachment->name,'"\\').'"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    private function visible($student)
    {
        return $this->catalog->messages($student)->whereNull('moderated_at');
    }

    private function presence(int $userId, ?string $room, bool $typing): void
    {
        ChatPresence::updateOrCreate(['user_id'=>$userId],[
            'seen_at'=>now(),'typing_until'=>$typing ? now()->addSeconds(8) : null,'room_key'=>$room,
        ]);
    }
}
