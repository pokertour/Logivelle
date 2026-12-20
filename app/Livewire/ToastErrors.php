<?php

namespace App\Livewire;

use Illuminate\Validation\ValidationException;

trait ToastErrors
{
    public function exceptionToastErrors($e): void
    {
        if ($e instanceof ValidationException) {
            $this->dispatch('toast', message: $e->validator->errors()->first(), type: 'error');
        }
    }

    protected function reportError(string $name, string $message): void
    {
        $this->addError($name, $message);
        $this->dispatch('toast', message: $message, type: 'error');
    }
}
