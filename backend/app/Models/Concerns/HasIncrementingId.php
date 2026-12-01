<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use MongoDB\Operation\FindOneAndUpdate;

/**
 * ID integer auto-increment untuk dokumen MongoDB (pengganti AUTO_INCREMENT SQL).
 * Nomor urut disimpan per collection di collection `counters`, sehingga API
 * dan frontend tetap memakai ID angka seperti sebelumnya.
 */
trait HasIncrementingId
{
    public function initializeHasIncrementingId(): void
    {
        $this->incrementing = false;
        $this->keyType = 'int';
    }

    /**
     * Ditaruh di performInsert (bukan event `creating`) agar tetap jalan saat
     * seeder memakai WithoutModelEvents.
     */
    protected function performInsert(Builder $query)
    {
        if ($this->getKey() === null) {
            $this->setAttribute($this->getKeyName(), static::nextSequence($this->getTable()));
        }

        return parent::performInsert($query);
    }

    public static function nextSequence(string $name): int
    {
        $counter = (new static())->getConnection()
            ->getCollection('counters')
            ->findOneAndUpdate(
                ['_id' => $name],
                ['$inc' => ['seq' => 1]],
                ['upsert' => true, 'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER],
            );

        return (int) $counter['seq'];
    }
}
