<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Texto cifrado con APP_KEY. A diferencia del cast "encrypted", acepta filas antiguas en
 * texto plano (seed.sql). Si el valor sí está cifrado pero la llave no corresponde, falla:
 * nunca se muestra el texto cifrado como si fuera un mensaje.
 *
 * @implements CastsAttributes<string, string>
 */
class EncryptedText implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException $e) {
            if (Crypt::appearsEncrypted($value)) {
                throw $e;
            }

            return $value;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Crypt::encryptString((string) $value);
    }
}
