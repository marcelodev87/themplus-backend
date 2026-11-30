<?php

namespace Tests\Feature;

use App\Models\Enterprise;
use App\Models\Register;
use App\Models\User;
use App\Support\Pagination;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class RegisterPaginationTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Enterprise $enterprise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enterprise = $this->createEnterprise();
        $admin = $this->createUser($this->enterprise, ['position' => 'admin']);
        Sanctum::actingAs($admin);

        $this->createRegisters($this->enterprise, $admin, 25);
    }

    public function test_without_per_page_the_response_is_unchanged_and_has_no_meta(): void
    {
        $response = $this->getJson('/api/register/all')->assertOk();

        $this->assertCount(25, $response->json('registers'));
        $this->assertArrayNotHasKey('meta', $response->json());
    }

    public function test_per_page_returns_the_requested_page_with_meta(): void
    {
        $first = $this->getJson('/api/register/all?per_page=10')->assertOk();

        $this->assertCount(10, $first->json('registers'));
        $this->assertSame(
            ['current_page' => 1, 'last_page' => 3, 'per_page' => 10, 'total' => 25],
            $first->json('meta')
        );

        $last = $this->getJson('/api/register/all?per_page=10&page=3')->assertOk();

        $this->assertCount(5, $last->json('registers'));
        $this->assertSame(3, $last->json('meta.current_page'));
    }

    public function test_pages_do_not_repeat_or_skip_records(): void
    {
        $ids = [];
        foreach ([1, 2, 3] as $page) {
            $ids = array_merge($ids, collect($this->getJson("/api/register/all?per_page=10&page={$page}")->json('registers'))->pluck('id')->all());
        }

        $this->assertCount(25, $ids);
        $this->assertCount(25, array_unique($ids));
    }

    public function test_invalid_per_page_falls_back_to_the_full_list(): void
    {
        foreach (['abc', '0', '-5', ''] as $value) {
            $response = $this->getJson('/api/register/all?per_page='.$value)->assertOk();

            $this->assertCount(25, $response->json('registers'), "per_page={$value}");
            $this->assertArrayNotHasKey('meta', $response->json());
        }
    }

    public function test_per_page_is_capped(): void
    {
        $response = $this->getJson('/api/register/all?per_page=100000')->assertOk();

        $this->assertSame(Pagination::MAX_PER_PAGE, $response->json('meta.per_page'));
    }

    public function test_registers_of_another_enterprise_are_never_listed(): void
    {
        $other = $this->createEnterprise();
        $otherUser = $this->createUser($other);
        $this->createRegisters($other, $otherUser, 7);

        $this->assertCount(25, $this->getJson('/api/register/all')->json('registers'));
        $this->assertSame(25, $this->getJson('/api/register/all?per_page=10')->json('meta.total'));
    }

    public function test_invalid_period_is_still_rejected(): void
    {
        $this->getJson('/api/register/invalido?per_page=10')
            ->assertStatus(500)
            ->assertJsonPath('message', 'Período inválido: invalido');
    }

    private function createRegisters(Enterprise $enterprise, User $user, int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Register::create([
                'user_id' => $user->id,
                'enterprise_id' => $enterprise->id,
                'action' => 'created',
                'target' => 'movement',
                'identification' => "movimentacao {$i}",
                'date_register' => now()->format('d-m-Y H:i:s'),
            ]);
        }
    }
}
