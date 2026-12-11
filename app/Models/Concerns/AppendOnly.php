<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * For history records that must never be changed or deleted once written
 * (notes, timeline entries, transfer audits, audit logs).
 *
 * @mixin Model
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (Model $model): void {
            throw new LogicException(sprintf('%s records are append-only and cannot be modified.', class_basename($model)));
        });

        static::deleting(function (Model $model): void {
            throw new LogicException(sprintf('%s records are append-only and cannot be deleted.', class_basename($model)));
        });
    }
}
