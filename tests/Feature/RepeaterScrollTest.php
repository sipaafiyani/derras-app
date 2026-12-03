<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RepeaterScrollTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeater_detail_artikel_punya_class_scroll(): void
    {
        $this->actingAs(User::factory()->create());
        $html = Livewire::test(\App\Filament\Resources\Pengirimen\Pages\CreatePengiriman::class)->html();
        $this->assertStringContainsString('fi-repeater-scroll', $html);
    }

    public function test_css_scroll_di_render_hook_panel(): void
    {
        config(['app.env' => 'local']);
        $this->actingAs(User::factory()->create());
        $html = $this->get('/admin/pengirimans/create')->assertOk()->getContent();
        $this->assertStringContainsString('.fi-repeater-scroll .fi-fo-repeater-items', $html);
        $this->assertStringContainsString('max-height: 44rem', $html);
        $this->assertStringContainsString('overflow-y: auto', $html);
    }
}
