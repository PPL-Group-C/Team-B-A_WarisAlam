<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard;

/** /admin, where everyone lands after login, sends each role to its own work page. */
class RoleHome extends Dashboard
{
    protected static bool $shouldRegisterNavigation = false;

    public function mount(): void
    {
        $user = auth()->user();

        $this->redirect(match (true) {
            $user->isAdmin() => route('filament.admin.resources.users.index'),
            $user->can('moderate-reports') => route('moderation.index'),
            $user->can('handle-agency-reports') => route('agency.index'),
            default => url('/'),
        });
    }
}
