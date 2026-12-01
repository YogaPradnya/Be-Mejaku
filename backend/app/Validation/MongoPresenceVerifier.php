<?php

namespace App\Validation;

use Illuminate\Validation\DatabasePresenceVerifier;

/**
 * Rule `exists`/`unique` untuk MongoDB. ID dokumen disimpan sebagai integer,
 * sedangkan input request (query string, form, Rule::unique()->ignore())
 * sering berupa string angka; MongoDB menganggap "5" dan 5 berbeda.
 */
class MongoPresenceVerifier extends DatabasePresenceVerifier
{
    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = [])
    {
        if ($excludeId !== null && $excludeId !== 'NULL') {
            $excludeId = $this->normalize($idColumn ?: 'id', $excludeId);
        }

        return parent::getCount(
            $collection,
            $column,
            $this->normalize($column, $value),
            $excludeId,
            $idColumn,
            $extra,
        );
    }

    public function getMultiCount($collection, $column, array $values, array $extra = [])
    {
        $values = array_map(fn ($value) => $this->normalize($column, $value), $values);

        return parent::getMultiCount($collection, $column, $values, $extra);
    }

    private function normalize(string $column, mixed $value): mixed
    {
        $isIdColumn = $column === 'id' || $column === '_id' || str_ends_with($column, '_id');

        if ($isIdColumn && is_string($value) && preg_match('/^-?\d+$/', $value)) {
            return (int) $value;
        }

        return $value;
    }
}
