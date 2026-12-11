<?php

namespace App\Services;

use App\Models\CurriculumRevision;
use Illuminate\Database\Eloquent\Model;

final class CurriculumRevisionWriter
{
    public function record(Model $model, string $type, string $action, ?int $userId, ?array $snapshot = null): void
    {
        $entityId = (string) $model->getKey();
        $revision = (int) CurriculumRevision::where('entity_type', $type)
            ->where('entity_id', $entityId)->max('revision') + 1;

        CurriculumRevision::create([
            'entity_type' => $type,
            'entity_id' => $entityId,
            'revision' => $revision,
            'action' => $action,
            'snapshot' => $snapshot ?? $model->getAttributes(),
            'changed_by' => $userId,
        ]);
    }

    public function save(Model $model, array $values, string $type, ?int $userId): Model
    {
        $wasExisting = $model->exists;
        $before = $wasExisting ? $model->getAttributes() : null;
        $wasVerified = $wasExisting && $model->getAttribute('verification_status') === 'verified';
        $statusWasProvided = array_key_exists('verification_status', $values);
        $model->fill($values);

        if (!$wasExisting || $model->isDirty()) {
            if ($wasVerified && !$statusWasProvided) {
                $model->setAttribute('verification_status', 'needs_review');
            }
            $model->save();
            $this->record($model, $type, $wasExisting ? 'updated' : 'created', $userId, $before);
        }

        return $model;
    }
}
