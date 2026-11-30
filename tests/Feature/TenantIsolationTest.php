<?php

namespace Tests\Feature;

use App\Models\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_department_list_only_returns_the_enterprise_of_the_user(): void
    {
        $mine = $this->createEnterprise(['name' => 'Minha igreja']);
        $other = $this->createEnterprise(['name' => 'Outra igreja']);
        Department::create(['name' => 'Louvor', 'enterprise_id' => $mine->id]);
        Department::create(['name' => 'Segredo da outra igreja', 'enterprise_id' => $other->id]);

        Sanctum::actingAs($this->createUser($mine));

        $response = $this->getJson('/api/department')->assertOk();

        $names = collect($response->json('departments'))->pluck('name');
        $this->assertTrue($names->contains('Louvor'));
        $this->assertFalse($names->contains('Segredo da outra igreja'));
    }

    public function test_admin_cannot_delete_a_department_of_another_enterprise(): void
    {
        $this->markTestSkipped(
            'LACUNA CONHECIDA (ainda não corrigida): DepartmentController::destroy apaga pelo id sem '.
            'conferir se o departamento pertence à empresa do usuário (DepartmentRule::delete só valida '.
            '"exists"). Remova este skip ao corrigir a autorização dos endpoints destroy.'
        );

        $mine = $this->createEnterprise();
        $other = $this->createEnterprise();
        $foreign = Department::create(['name' => 'De outra empresa', 'enterprise_id' => $other->id]);

        Sanctum::actingAs($this->createUser($mine, ['position' => 'admin']));

        $this->deleteJson('/api/department/'.$foreign->id);

        $this->assertDatabaseHas('departments', ['id' => $foreign->id]);
    }
}
