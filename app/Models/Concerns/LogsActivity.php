<?php

namespace App\Models\Concerns;

use App\Services\ActivityLogger;
use Illuminate\Support\Arr;

trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function ($model) {
            $model->recordActivityLog('create', [
                'new' => $model->activityAttributes($model->getAttributes()),
            ]);
        });

        static::updated(function ($model) {
            $changedKeys = array_keys($model->getChanges());
            $fieldChanges = array_diff($changedKeys, ['updated_at']);
            if (empty($fieldChanges)) {
                return;
            }

            $old = Arr::only($model->getOriginal(), $fieldChanges);
            $new = Arr::only($model->getChanges(), $fieldChanges);

            $model->recordActivityLog('update', [
                'old' => $model->activityAttributes($old),
                'new' => $model->activityAttributes($new),
            ]);
        });

        static::deleted(function ($model) {
            $model->recordActivityLog('delete', [
                'old' => $model->activityAttributes($model->getOriginal()),
            ]);
        });
    }

    protected function recordActivityLog(string $action, array $changes): void
    {
        $className = class_basename($this);
        $label = $this->getAttribute('name')
            ?? $this->getAttribute('kode')
            ?? $this->getAttribute('order_id')
            ?? $this->getAttribute('order_number')
            ?? $this->getKey();

        ActivityLogger::log(
            $action,
            $this,
            "{$action} {$className} #{$this->getKey()}" . ($label ? " ({$label})" : ''),
            $changes
        );
    }

    protected function activityAttributes(array $attributes): array
    {
        $hidden = array_unique(array_merge($this->getHidden(), [
            'password',
            'remember_token',
            'token',
            'created_at',
            'updated_at',
        ]));

        return collect($attributes)
            ->except($hidden)
            ->map(function ($value) {
                if (is_null($value) || is_scalar($value)) {
                    return $value;
                }
                if (is_array($value)) {
                    return $value;
                }
                return (string) $value;
            })
            ->all();
    }
}
