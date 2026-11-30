<?php

namespace Tests\Unit;

use App\Models\Register;
use App\Models\User;
use App\Services\RegisterTextService;
use Tests\TestCase;

class RegisterTextServiceTest extends TestCase
{
    private function register(string $target, string $action, string $identification): Register
    {
        $register = new Register([
            'action' => $action,
            'target' => $target,
            'identification' => $identification,
            'date_register' => '05-03-2025 14:30:00',
        ]);
        $register->setRelation('user', new User(['name' => 'Maria Silva', 'email' => 'maria@example.com']));

        return $register;
    }

    public function test_describes_a_created_movement(): void
    {
        $register = $this->register('movement', 'created', '1234.50|Receita|Conta Corrente|98765-4|0001|Dizimos|2025-01-31');

        $text = (new RegisterTextService)->treatTextRegister($register);

        $this->assertStringContainsString('criou uma nova movimentação', $text);
        $this->assertStringContainsString('R$ 1.234,50', $text);
        $this->assertStringContainsString('Número conta: 98765-4 / Agência: 0001', $text);
        $this->assertStringContainsString('31/01/2025', $text);
    }

    public function test_describes_a_movement_inserted_from_a_spreadsheet(): void
    {
        $register = $this->register('movement', 'insert', '1234.50|Receita|Conta Corrente|98765-4|0001|Dizimos|2025-01-31');

        $text = (new RegisterTextService)->treatTextRegister($register);

        $this->assertStringContainsString('a partir de uma inserção de planilha', $text);
        $this->assertStringContainsString('Número conta: 98765-4 / Agência: 0001', $text);
    }

    public function test_spreadsheet_movement_without_account_number_shows_not_defined(): void
    {
        // Regressão: $parts[3 === '' ? ... : ...] lia uma chave inexistente e quebrava o relatório.
        $register = $this->register('movement', 'insert', '1234.50|Receita|Conta Corrente|||Dizimos|2025-01-31');

        $text = (new RegisterTextService)->treatTextRegister($register);

        $this->assertStringContainsString('Número conta: Não definido / Agência: Não definido', $text);
    }

    public function test_list_entry_carries_the_user_and_the_action(): void
    {
        $register = $this->register('movement', 'created', '1234.50|Receita|Conta|1|2|Dizimos|2025-01-31');

        $entries = (new RegisterTextService)->treatRegister(collect([$register]));

        $this->assertCount(1, $entries);
        $this->assertSame('created', $entries[0]['action']);
        $this->assertSame('Maria Silva', $entries[0]['user_name']);
        $this->assertSame('maria@example.com', $entries[0]['user_email']);
        $this->assertSame('05-03-2025 14:30:00', $entries[0]['date']);
    }

    public function test_unknown_target_produces_no_entries(): void
    {
        $entries = (new RegisterTextService)->treatRegister(collect([$this->register('desconhecido', 'created', 'x')]));

        $this->assertSame([], $entries);
    }
}
