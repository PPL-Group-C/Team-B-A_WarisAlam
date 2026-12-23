<?php

namespace App\Filament\Pages\Auth;

use App\Support\PhotoMetadata;
use App\Support\Reputation;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/** PBI-03 (FR-04): everyone edits their own name, photo, email and password; citizens also see their points. */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        $user = $this->getUser();

        return $schema->components([
            FileUpload::make('avatar_path')->label('Foto profil')->avatar()
                ->acceptedFileTypes(['image/jpeg', 'image/png'])->maxSize(2048)
                ->helperText('JPG atau PNG, maksimal 2 MB.')
                ->disk('public')
                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => $this->storePhoto($file)),
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
            TextEntry::make('points')->label('Poin reputasi')
                ->state(Reputation::score((int) $user->reputation_points).' poin, '.Reputation::tier((int) $user->reputation_points))
                ->url(route('reputation.index'))
                ->hidden($user->hasAnyRole(['moderator', 'instansi', 'admin', 'superadmin'])),
        ]);
    }

    /** Only files in the user's own folder are removed, whatever path the browser sent. */
    protected function afterSave(): void
    {
        $disk = Storage::disk('public');
        $user = $this->getUser();

        $disk->delete(array_diff($disk->files($user->avatarFolder()), [$user->avatar_path]));
    }

    private function storePhoto(TemporaryUploadedFile $file): string
    {
        try {
            $photo = PhotoMetadata::strip($file->get());
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['data.avatar_path' => 'Foto rusak. Pilih foto lain.']);
        }

        $path = $this->getUser()->avatarFolder().'/'.$file->hashName();
        Storage::disk('public')->put($path, $photo);

        return $path;
    }
}
