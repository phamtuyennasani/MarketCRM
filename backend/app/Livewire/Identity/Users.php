<?php

namespace App\Livewire\Identity;

class Users extends ManageIdentity
{
    protected function kind(): string
    {
        return 'users';
    }
}
