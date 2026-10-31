<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_security_headers(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_the_first_admin_is_created_from_the_command_line(): void
    {
        $this->artisan('app:create-admin', ['--name' => 'Quản trị', '--email' => 'admin@congty.test'])
            ->expectsQuestion('Mật khẩu (tối thiểu 12 ký tự, có chữ hoa, chữ thường và số)', 'MatKhauManh2026')
            ->expectsQuestion('Nhập lại mật khẩu', 'MatKhauManh2026')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'admin@congty.test')->firstOrFail();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('MatKhauManh2026', $admin->password));
    }

    public function test_an_existing_email_is_not_overwritten(): void
    {
        User::factory()->create(['email' => 'admin@congty.test']);

        $this->artisan('app:create-admin', ['--name' => 'X', '--email' => 'admin@congty.test'])->assertFailed();
    }
}
