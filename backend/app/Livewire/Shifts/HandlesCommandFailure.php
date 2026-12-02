<?php

namespace App\Livewire\Shifts;

use App\Support\Errors\DomainError;
use Closure;
use Illuminate\Validation\ValidationException;

trait HandlesCommandFailure
{
    public string $notice = '';

    public string $failure = '';

    /** @param Closure(): void $command */
    protected function submitCommand(Closure $command): void
    {
        $this->resetValidation();
        $this->notice = '';
        $this->failure = '';
        try {
            $command();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        }
    }
}
