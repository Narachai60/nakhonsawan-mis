<?php

namespace App\Models;

use App\Services\WorkspaceDatabase;

class WorkspaceUser extends User
{
    protected $table = 'users';

    public function getConnectionName()
    {
        return WorkspaceDatabase::name();
    }

    public function canUseModule(string $module): bool
    {
        return WorkspaceDatabase::connection()->table('workspace_user_permissions')
            ->where('user_id', $this->getKey())->where('module', $module)->exists();
    }
}
