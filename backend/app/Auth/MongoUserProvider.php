<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;

/**
 * Klaim `sub` JWT selalu string ("1"), sedangkan _id user di MongoDB integer;
 * tanpa konversi, user tidak pernah ditemukan dan semua request admin 401.
 * Akun nonaktif diperlakukan seperti tidak ada, sehingga login ditolak dan
 * token yang masih beredar langsung tidak berlaku.
 */
class MongoUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        return $this->onlyActive(parent::retrieveById($this->normalizeId($identifier)));
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        return $this->onlyActive(parent::retrieveByToken($this->normalizeId($identifier), $token));
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        return $this->onlyActive(parent::retrieveByCredentials($credentials));
    }

    private function onlyActive($user)
    {
        return $user && $user->is_active === false ? null : $user;
    }

    private function normalizeId(mixed $identifier): mixed
    {
        return is_string($identifier) && ctype_digit($identifier) ? (int) $identifier : $identifier;
    }
}
