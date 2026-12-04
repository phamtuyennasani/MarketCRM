<?php

namespace Tests\Feature\Core\Bootstrap;

use App\Models\User;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    public function test_account_with_a_string_id_can_update_its_name_and_retain_its_own_email(): void
    {
        $user = User::factory()->create();
        $this->assertIsString($user->id);
        $this->actingAs($user);
        Livewire::test('pages::settings.profile')->set('name', 'Nguyễn Thị Phương')
            ->call('updateProfileInformation')->assertHasNoErrors();
        $this->assertSame('Nguyễn Thị Phương', $user->fresh()->name);
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_profile_email_uniqueness_still_checks_other_accounts(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user);
        Livewire::test('pages::settings.profile')->set('email', $other->email)
            ->call('updateProfileInformation')->assertHasErrors(['email' => 'unique']);
        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertSame($other->email, $other->fresh()->email);
    }
}
