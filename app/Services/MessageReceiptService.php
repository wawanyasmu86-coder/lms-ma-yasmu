<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MessageReceiptService
{
    public function markDelivered(int $userId, Collection $messages): void
    {
        $now = now();
        $rows = $messages->where('sender_id', '!=', $userId)->map(fn ($message) => [
            'user_id' => $userId,
            'message_id' => $message->id,
            'delivered_at' => $now,
        ])->values()->all();

        if ($rows) DB::table('message_deliveries')->insertOrIgnore($rows);
    }

    public function markRead(int $userId, Collection $messages): void
    {
        $incoming = $messages->where('sender_id', '!=', $userId);
        $this->markDelivered($userId, $messages);
        $now = now();
        $rows = $incoming->map(fn ($message) => [
            'user_id' => $userId,
            'message_id' => $message->id,
            'read_at' => $now,
        ])->values()->all();

        if ($rows) DB::table('message_reads')->insertOrIgnore($rows);
    }

    public function decorateOutgoing(Collection $messages, int $userId): Collection
    {
        $outgoing = $messages->where('sender_id', $userId);
        if ($outgoing->isEmpty()) return $messages;

        $ids = $outgoing->pluck('id')->all();
        $readRows = DB::table('message_reads')->whereIn('message_id', $ids)->get(['message_id','user_id'])->groupBy('message_id');
        $deliveryRows = DB::table('message_deliveries')->whereIn('message_id', $ids)->get(['message_id','user_id'])->groupBy('message_id');
        $classIds = $outgoing->pluck('classroom_id')->unique()->all();
        $studentRows = DB::table('students')->whereIn('classroom_id', $classIds)->get(['id', 'user_id', 'classroom_id']);
        $studentsById = $studentRows->keyBy('id');
        $classTeachers = DB::table('classrooms')->whereIn('id', $classIds)->pluck('teacher_id', 'id');

        foreach ($outgoing as $message) {
            $classTeacher = (int) ($classTeachers[$message->classroom_id] ?? 0);
            if ($message->scope === 'private') {
                $targetStudent = $message->student_id ? $studentsById->get($message->student_id) : null;
                $targetUser = $targetStudent ? (int) $targetStudent->user_id : $classTeacher;
                if ($targetUser === (int) $message->sender_id) $targetUser = $classTeacher;
                $audience = $targetUser && $targetUser !== (int) $message->sender_id ? [$targetUser] : [];
            } else {
                $audience = $studentRows->where('classroom_id',$message->classroom_id)->pluck('user_id')->map(fn ($id)=>(int) $id)->all();
                if ($classTeacher) $audience[] = $classTeacher;
                $audience = array_values(array_unique(array_filter($audience,fn ($id)=>(int) $id !== (int) $message->sender_id)));
            }

            $total = count($audience);
            $read = $readRows->get($message->id,collect())->whereIn('user_id',$audience)->count();
            $delivered = $deliveryRows->get($message->id,collect())->whereIn('user_id',$audience)->count();
            $message->setAttribute('receipt', [
                'status' => $total > 0 && $read >= $total ? 'read' : ($delivered > 0 ? 'delivered' : 'sent'),
                'delivered' => $delivered,
                'read' => $read,
                'total' => $total,
            ]);
        }

        return $messages;
    }

    public function audience(int $classroomId, ?int $studentId, string $scope, int $senderId): array
    {
        $teacherId = (int) DB::table('classrooms')->where('id', $classroomId)->value('teacher_id');
        if ($scope === 'private') {
            $studentUserId = $studentId ? (int) DB::table('students')->where('id', $studentId)->value('user_id') : 0;
            $recipient = $studentUserId && $studentUserId !== $senderId ? $studentUserId : $teacherId;
            return $recipient && $recipient !== $senderId ? [$recipient] : [];
        }

        return DB::table('students')->where('classroom_id', $classroomId)->pluck('user_id')
            ->push($teacherId)->filter(fn ($id) => (int) $id !== $senderId && (int) $id > 0)
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function info($message, int $viewerId): array
    {
        $audience = $this->audience((int) $message->classroom_id, $message->student_id ? (int) $message->student_id : null,
            (string) $message->scope, (int) $message->sender_id);
        $readers = DB::table('message_reads')->join('users', 'users.id', '=', 'message_reads.user_id')
            ->where('message_reads.message_id', $message->id)->whereIn('message_reads.user_id', $audience)
            ->orderBy('message_reads.read_at')->get(['users.id', 'users.name', 'message_reads.read_at']);
        $delivered = DB::table('message_deliveries')->join('users', 'users.id', '=', 'message_deliveries.user_id')
            ->where('message_deliveries.message_id', $message->id)->whereIn('message_deliveries.user_id', $audience)
            ->pluck('message_deliveries.user_id')->map(fn ($id) => (int) $id)->all();
        $readIds = $readers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $pending = array_values(array_diff($audience, $readIds));
        $names = $pending ? DB::table('users')->whereIn('id', $pending)->orderBy('name')->pluck('name')->all() : [];

        return [
            'readers' => $readers,
            'unread' => $names,
            'delivered' => count(array_unique($delivered)),
            'total' => count($audience),
            'viewer_id' => $viewerId,
        ];
    }
}
