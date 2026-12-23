<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Spatie\Permission\Models\Role;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function beforeCreate(): void
    {
        $user = auth()->user();

        abort_unless(
            $user && $user->hasAnyRole(['admin', 'superadmin']),
            403
        );

        $allowedRoles = $user->hasRole('superadmin')
            ? ['admin', 'warga', 'moderator', 'instansi']
            : ['warga', 'moderator', 'instansi'];

        $allowedRoleIds = Role::query()
            ->whereIn('name', $allowedRoles)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        $submittedRoleIds = collect($this->data['roles'] ?? [])
            ->map(fn ($id) => (int) $id);

        abort_if(
            $submittedRoleIds->isEmpty()
                || $submittedRoleIds->diff($allowedRoleIds)->isNotEmpty(),
            403,
            'You are not authorized to assign one or more selected roles.'
        );
    }

    protected function afterCreate(): void
    {
        $provinces = $this->data['assigned_provinces'] ?? [];

        foreach ($provinces as $province) {
            $this->record->provinces()->create([
                'province' => $province,
            ]);
        }
    }
}