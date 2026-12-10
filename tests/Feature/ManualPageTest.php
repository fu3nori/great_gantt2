<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManualPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        User::factory()->create(['is_system_admin' => true]);
    }

    public function test_top_page_shows_manual_button(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-manual-button', false)
            ->assertSee(route('manual'), false);
    }

    public function test_manual_page_is_available_to_guests_with_screenshots_and_back_button(): void
    {
        $response = $this->get('/manual')->assertOk();

        $response->assertSee('Great Gantt マニュアル')
            ->assertSee('images/manual/01-top.jpg', false)
            ->assertSee('images/manual/17-invite-sent.jpg', false)
            ->assertSee('data-manual-back', false);

        foreach (glob(public_path('images/manual/*.jpg')) as $image) {
            $this->assertGreaterThan(0, filesize($image));
        }
        $this->assertCount(17, glob(public_path('images/manual/*.jpg')));
    }
}
