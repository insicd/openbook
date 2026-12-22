<?php

namespace Tests\Feature\Admin;

use App\Infrastructure\Database\SystemSetting;
use App\Infrastructure\Media\AttachmentImageFormats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\ExecutableFinder;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

class ImageSettingsTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    public function test_admin_can_disable_a_broken_tool_but_cannot_enable_it(): void
    {
        $admin = $this->createFullAccount('adminimages');
        $admin->forceFill(['is_admin' => true, 'is_moderator' => true])->save();
        $this->actingAs($admin)->get(route('admin.images.edit'))->assertOk()->assertSee('name="vips_enabled"', false);

        $data = ['vips_path' => '/missing/vips', 'vips_enabled' => true];
        $this->put(route('admin.images.update'), $data)->assertSessionHasErrors('vips_path');
        $this->assertNull(SystemSetting::get('vips_path'));

        SystemSetting::put('vips_enabled', '1');
        SystemSetting::put('vips_path', $data['vips_path']);
        $this->get(route('admin.images.edit'))->assertSee(__('openbook.admin.settings.vips_error_binary'));
        $data['vips_enabled'] = false;
        $this->put(route('admin.images.update'), $data)->assertRedirect(route('admin.images.edit'));
        $this->assertFalse(SystemSetting::getBool('vips_enabled', true));
        $this->assertFalse(config('openbook.media.vips_enabled'));
    }

    public function test_admin_can_activate_installed_vips(): void
    {
        $binary = (new ExecutableFinder)->find('vips');
        if (! $binary || ! getenv('OPENBOOK_TEST_VIPS')) {
            $this->markTestSkipped('Set OPENBOOK_TEST_VIPS=1 with libvips 8.19+ and Ultra HDR installed.');
        }

        $admin = $this->createFullAccount('adminvips');
        $admin->forceFill(['is_admin' => true, 'is_moderator' => true])->save();
        $this->actingAs($admin)->put(route('admin.images.update'), [
            'vips_path' => $binary, 'vips_enabled' => true,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.images.edit'));
        $this->assertTrue(SystemSetting::getBool('vips_enabled'));
        $this->assertSame($binary, config('openbook.media.vips_path'));
        $this->assertTrue(AttachmentImageFormats::allows('image/avif'));

        $avif = base_path('tests/Fixtures/Media/apple-grid.avif');
        $this->assertSame([1536, 1152], AttachmentImageFormats::dimensions($avif, 'image/avif'));
    }
}
