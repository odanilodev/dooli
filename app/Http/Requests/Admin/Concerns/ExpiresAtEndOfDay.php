<?php

namespace App\Http\Requests\Admin\Concerns;

/**
 * A expiração pode ser informada só com a data: o acesso vale até o fim do dia.
 */
trait ExpiresAtEndOfDay
{
    protected function prepareForValidation(): void
    {
        $value = $this->input('expired_at');

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $this->merge(['expired_at' => "{$value} 23:59:59"]);
        }
    }
}
