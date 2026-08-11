<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class StaffAccountService
{
    public static function create(array $data, bool $active): Staff
    {
        return DB::transaction(function () use ($data, $active) {
            $password = $data['password'];
            unset($data['password']);
            $data['is_active'] = $active;
            $staff = Staff::create($data);
            User::create([
                'staff_id' => $staff->id,
                'name' => $staff->name,
                'email' => $staff->email,
                'password' => $password,
                'role' => 'staff',
                'is_active' => $active,
            ]);
            return $staff->load('user');
        });
    }

    public static function update(Staff $staff, array $data, bool $active): Staff
    {
        return DB::transaction(function () use ($staff, $data, $active) {
            $password = $data['password'] ?? null;
            unset($data['password']);
            $data['is_active'] = $active;
            $staff->update($data);

            $userData = [
                'name' => $staff->name,
                'email' => $staff->email,
                'role' => 'staff',
                'is_active' => $active,
            ];
            if ($password) $userData['password'] = $password;

            $user = $staff->user;
            if ($user) {
                $user->update($userData);
            } else {
                $userData['staff_id'] = $staff->id;
                $userData['password'] = $password;
                User::create($userData);
            }
            if (! $active) $staff->user?->apiTokens()->delete();
            return $staff->fresh('user');
        });
    }

    public static function deactivateLogin(Staff $staff): void
    {
        if ($staff->user) {
            $staff->user->apiTokens()->delete();
            $staff->user->update(['is_active' => false]);
        }
    }
}
