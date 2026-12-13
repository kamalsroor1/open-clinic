<?php

namespace App\Support;

class NationalId
{
    /** 29901011234512 -> 29••••••••••12 */
    public static function mask(?string $id): ?string
    {
        if ($id === null || strlen($id) < 4) {
            return $id;
        }

        return substr($id, 0, 2).str_repeat('•', strlen($id) - 4).substr($id, -2);
    }
}
