<?php

namespace Tests\Feature;

use App\Models\DamageReport;
use App\Models\User;
use Database\Factories\DamageReportFactory;
use Database\Factories\HeritageSiteFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DraftReportTest extends TestCase
{
    use RefreshDatabase;

    private function draft(User $owner, int $photos = 0): DamageReport
    {
        Storage::fake('public');
        $draft = DamageReportFactory::new()->create([
            'user_id' => $owner->id, 'status' => 'draft', 'submitted_at' => null, 'category' => null,
        ]);

        for ($i = 0; $i < $photos; $i++) {
            $path = "reports/{$draft->id}/{$i}.jpg";
            Storage::disk('public')->put($path, 'x');
            $draft->photos()->create(['path' => $path, 'original_name' => "{$i}.jpg", 'size_kb' => 1]);
        }

        return $draft;
    }

    private function form(DamageReport $draft, array $overrides = []): array
    {
        return [
            'intent' => 'submit', 'heritage_site_id' => $draft->heritage_site_id,
            'latitude' => -7.752, 'longitude' => 110.4914, 'category' => 'vandalism', 'severity' => 3,
            'description' => 'Ditemukan coretan spidol permanen pada relief.', 'declaration' => '1',
            ...$overrides,
        ];
    }

    public function test_owner_opens_the_draft_with_its_values(): void
    {
        $me = User::factory()->create();
        $draft = $this->draft($me, photos: 1);

        $this->actingAs($me)->get(route('reports.edit', $draft))->assertOk()
            ->assertSee(route('reports.update', $draft))
            ->assertViewHas('initial', fn (array $initial) => $initial['old']['heritage_site_id'] === $draft->heritage_site_id
                && $initial['savedPhotos']->count() === 1);
        $this->get('/laporan/saya')->assertSee(route('reports.edit', $draft));
    }

    public function test_saving_a_new_draft_stays_on_that_draft(): void
    {
        $site = HeritageSiteFactory::new()->create();

        $response = $this->actingAs(User::factory()->create())
            ->post(route('reports.store'), ['intent' => 'draft', 'heritage_site_id' => $site->id]);

        $response->assertRedirect(route('reports.edit', DamageReport::sole()));
    }

    public function test_saving_again_updates_the_same_draft(): void
    {
        $me = User::factory()->create();
        $draft = $this->draft($me);

        $this->actingAs($me)->put(route('reports.update', $draft),
            $this->form($draft, ['intent' => 'draft', 'description' => 'Baru', 'declaration' => null]))
            ->assertRedirect(route('reports.edit', $draft));

        $this->assertDatabaseCount('damage_reports', 1);
        $this->assertDatabaseHas('damage_reports', ['id' => $draft->id, 'status' => 'draft', 'description' => 'Baru']);
    }

    public function test_draft_with_a_saved_photo_can_be_submitted_without_a_new_one(): void
    {
        $me = User::factory()->create();
        $draft = $this->draft($me, photos: 1);

        $this->actingAs($me)->put(route('reports.update', $draft), $this->form($draft))
            ->assertSessionHasNoErrors()->assertRedirect(route('reports.create'));

        $draft->refresh();
        $this->assertSame('pending', $draft->status);
        $this->assertNotNull($draft->submitted_at);
        $this->assertSame(1, $draft->photos()->count());
    }

    public function test_removing_the_only_photo_blocks_submit_and_keeps_the_file(): void
    {
        $me = User::factory()->create();
        $draft = $this->draft($me, photos: 1);
        $photo = $draft->photos()->first();

        $this->actingAs($me)->put(route('reports.update', $draft), $this->form($draft, ['remove_photos' => [$photo->id]]))
            ->assertSessionHasErrors('photos');

        Storage::disk('public')->assertExists($photo->path);
        $this->assertSame('draft', $draft->refresh()->status);
    }

    public function test_removed_photo_is_deleted_and_the_limit_counts_saved_ones(): void
    {
        $me = User::factory()->create();
        $draft = $this->draft($me, photos: 5);
        $first = $draft->photos()->first();
        $new = [UploadedFile::fake()->image('new.jpg')];

        $this->actingAs($me)->put(route('reports.update', $draft), $this->form($draft, ['photos' => $new]))
            ->assertSessionHasErrors('photos');

        $this->put(route('reports.update', $draft), $this->form($draft, ['photos' => $new, 'remove_photos' => [$first->id]]))
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($first->path);
        $this->assertSame(5, $draft->photos()->count());
    }

    public function test_only_the_owner_of_a_draft_can_edit_it(): void
    {
        $me = User::factory()->create();
        $draft = $this->draft($me);
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('reports.edit', $draft))->assertNotFound();
        $this->put(route('reports.update', $draft), $this->form($draft))->assertNotFound();

        $draft->update(['status' => 'pending']);
        $this->actingAs($me)->get(route('reports.edit', $draft))->assertNotFound();
        $this->put(route('reports.update', $draft), $this->form($draft))->assertNotFound();
    }

    public function test_cannot_remove_another_reports_photo(): void
    {
        $me = User::factory()->create();
        $theirs = $this->draft(User::factory()->create(), photos: 1);
        $photo = $theirs->photos()->first();
        $mine = DamageReportFactory::new()->create(['user_id' => $me->id, 'status' => 'draft']);

        $this->actingAs($me)->put(route('reports.update', $mine),
            $this->form($mine, ['intent' => 'draft', 'remove_photos' => [$photo->id]]));

        $this->assertDatabaseHas('report_photos', ['id' => $photo->id]);
    }
}
