<?php
namespace Tests\Feature;
use App\Models\User;
use App\Models\Video;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

// Seed tidak boleh membuat akun admin berpassword tetap (repo publik).
class SeederSecurityTest extends TestCase {
    use RefreshDatabase;
    // Seed CLI: uploader contoh bukan admin dan password-nya tidak diketahui.
    public function test_cli_seed_creates_no_known_admin(): void {
        (new DatabaseSeeder())->run(seedDummy: true);
        $this->assertDatabaseMissing('users', ['email' => 'admin@streamvid.test']);
        $this->assertSame(0, User::where('role', 'admin')->count());
        $sample = User::where('email', 'sample@streamvid.test')->first();
        $this->assertNotNull($sample);
        $this->assertSame('user', $sample->role);
        $this->assertTrue(Video::count() > 0);
        $this->assertSame($sample->id, Video::first()->user_id);
    }
    // Seed installer: video dummy milik admin yang dibuat di wizard.
    public function test_installer_seed_uses_installer_admin_as_owner(): void {
        $admin = User::create(['name' => 'Owner', 'username' => 'owner',
            'email' => 'owner@example.com', 'password' => Hash::make('Owner123!'),
            'role' => 'admin', 'terms_accepted_at' => now()]);
        (new DatabaseSeeder())->run(seedDummy: true, owner: $admin);
        $this->assertSame(1, User::count());
        $this->assertTrue(Video::count() > 0);
        $this->assertSame($admin->id, Video::first()->user_id);
    }
}
