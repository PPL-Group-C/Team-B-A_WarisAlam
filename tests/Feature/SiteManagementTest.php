<?php

namespace Tests\Feature;

use App\Filament\Resources\Sites\Pages\CreateSite;
use App\Filament\Resources\Sites\Pages\EditSite;
use App\Filament\Resources\Sites\Pages\ListSites;
use App\Models\HeritageSite;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\CreatesRoleUsers;
use Tests\TestCase;

/** PBI-07 (create, edit, delete sites) and PBI-08 (photos and coordinates). */
class SiteManagementTest extends TestCase
{
    use CreatesRoleUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function loginAsAdmin(): void
    {
        $this->actingAs($this->userWithRole('admin', ['is_active' => true]));
    }

    private function data(array $changes = []): array
    {
        return [
            'name' => 'Candi Sewu',
            'registration_id' => 'CB-KLATEN-001',
            'type' => 'cultural',
            'province' => 'Jawa Tengah',
            'latitude' => '-7.744000',
            'longitude' => '110.493000',
            ...$changes,
        ];
    }

    public function test_only_admins_can_open_the_pages(): void
    {
        $site = HeritageSiteFactory::new()->create();
        $pages = ['/admin/sites', '/admin/sites/create', "/admin/sites/{$site->id}/edit"];

        foreach (['admin' => 200, 'superadmin' => 200, 'moderator' => 403, 'instansi' => 403, 'warga' => 403] as $role => $status) {
            $this->actingAs($this->userWithRole($role, ['is_active' => true]));
            foreach ($pages as $page) {
                $this->get($page)->assertStatus($status);
            }
        }
    }

    public function test_new_site_with_photo_and_facts_appears_in_public(): void
    {
        $this->loginAsAdmin();
        $undo = Repeater::fake();

        Livewire::test(CreateSite::class)
            ->fillForm($this->data([
                'facts' => [['label' => 'Periode', 'value' => 'Abad ke-8 M']],
                'photos' => [['path' => [UploadedFile::fake()->image('sewu.jpg')], 'caption' => 'Candi utama']],
            ]))
            ->call('create')->assertHasNoFormErrors();
        $undo();

        $site = HeritageSite::sole();
        $this->assertSame('safe', $site->refresh()->status);
        Storage::disk('public')->assertExists($site->photos->sole()->path);

        $this->get("/sites/{$site->id}")->assertOk()->assertSee('Candi Sewu')->assertSee('Abad ke-8 M')->assertSee('Candi utama');
        $this->getJson('/map/sites')->assertJsonFragment(['name' => 'Candi Sewu', 'lat' => -7.744, 'lng' => 110.493]);
    }

    public function test_wrong_input_is_refused(): void
    {
        $this->loginAsAdmin();
        HeritageSiteFactory::new()->create(['registration_id' => 'CB-KLATEN-001']);
        $undo = Repeater::fake();

        Livewire::test(CreateSite::class)
            ->fillForm($this->data([
                'name' => '',
                'province' => 'Jawa',
                'latitude' => '110.493', // swapped
                'longitude' => '-7.744',
                'photos' => [['path' => [UploadedFile::fake()->create('gambar.svg', 5, 'image/svg+xml')]]],
            ]))
            ->call('create')
            ->assertHasFormErrors(['name', 'registration_id', 'province', 'latitude', 'longitude', 'photos.0.path']);
        $undo();

        $this->assertDatabaseCount('heritage_sites', 1);
    }

    public function test_edit_keeps_the_calculated_score_and_removes_the_file_of_a_deleted_photo(): void
    {
        $this->loginAsAdmin();
        $site = HeritageSiteFactory::new()->create($this->data(['status' => 'watch', 'threat_score' => 7]));
        // The demo photos are SVG files, which can no longer be uploaded but must survive an edit.
        foreach (['sites/a.jpg', 'sites/b.svg'] as $i => $path) {
            Storage::disk('public')->put($path, 'x');
            $site->photos()->create(['path' => $path, 'sort_order' => $i]);
        }

        $page = Livewire::test(EditSite::class, ['record' => $site->id]);
        $keep = array_slice($page->get('data.photos'), 1, null, true);
        $page->set('data.photos', $keep)->fillForm(['name' => 'Candi Sewu Klaten'])->call('save')->assertHasNoFormErrors();

        $site->refresh();
        $this->assertSame(['Candi Sewu Klaten', 'watch', 7.0], [$site->name, $site->status, (float) $site->threat_score]);
        $this->assertSame(['sites/b.svg'], $site->photos->pluck('path')->all());
        Storage::disk('public')->assertMissing('sites/a.jpg')->assertExists('sites/b.svg');
    }

    public function test_site_without_reports_can_be_deleted_with_its_photos(): void
    {
        $this->loginAsAdmin();
        $site = HeritageSiteFactory::new()->create();
        Storage::disk('public')->put('sites/a.jpg', 'x');
        $site->photos()->create(['path' => 'sites/a.jpg']);

        Livewire::test(EditSite::class, ['record' => $site->id])->callAction(DeleteAction::class);

        $this->assertModelMissing($site);
        $this->assertDatabaseCount('site_photos', 0);
        Storage::disk('public')->assertMissing('sites/a.jpg');
    }

    public function test_site_with_reports_cannot_be_deleted(): void
    {
        $this->loginAsAdmin();
        $site = HeritageSiteFactory::new()->create();
        DamageReportFactory::new()->atSite($site)->create();

        Livewire::test(EditSite::class, ['record' => $site->id])->assertActionDisabled(DeleteAction::class);

        $this->assertModelExists($site);
    }

    public function test_list_can_be_searched(): void
    {
        $this->loginAsAdmin();
        $sewu = HeritageSiteFactory::new()->create($this->data());
        $other = HeritageSiteFactory::new()->create(['name' => 'Benteng Rotterdam']);

        Livewire::test(ListSites::class)->searchTable('Sewu')->assertCanSeeTableRecords([$sewu])->assertCanNotSeeTableRecords([$other]);
    }
}
