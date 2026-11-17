<?php

namespace Tests\Feature\Security;

use App\Models\Handover;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Transaction\TransactionTestCase;

class UploadThrottleTest extends TransactionTestCase
{
    public function test_upload_routes_are_rate_limited_per_user(): void
    {
        Storage::fake('local');
        config(['itams.security.uploads_per_minute' => 3]);

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([
            ['type' => 'device', 'device_id' => $this->device()->id],
        ]))->assertSessionHasNoErrors();
        $handover = Handover::firstOrFail();

        $upload = fn () => $this->actingAs($this->officer)->post(route('handovers.attach', $handover), [
            'file' => UploadedFile::fake()->create('signed.pdf', 20, 'application/pdf'),
        ]);

        for ($i = 0; $i < 3; $i++) {
            $upload()->assertRedirect();
        }
        $upload()->assertStatus(429);

        // Another user has their own allowance.
        $colleague = $this->makeUser('it-officer', [$this->unit]);
        $this->actingAs($colleague)->post(route('handovers.attach', $handover), [
            'file' => UploadedFile::fake()->create('signed.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
    }
}
