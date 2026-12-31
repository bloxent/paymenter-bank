<?php

namespace Paymenter\Extensions\Gateways\BloxentBank;

use App\Models\User;

class BankPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('admin.bxbank.view');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('admin.bxbank.update');
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
