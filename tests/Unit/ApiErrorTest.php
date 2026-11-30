<?php

namespace Tests\Unit;

use App\Support\ApiError;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use TypeError;

class ApiErrorTest extends TestCase
{
    public function test_keeps_messages_of_exceptions_thrown_on_purpose(): void
    {
        $this->assertSame('Falha ao criar departamento', ApiError::message(new \Exception('Falha ao criar departamento')));
        $this->assertSame('Valor inválido', ApiError::message(new \InvalidArgumentException('Valor inválido')));
        $this->assertSame('Unauthorized', ApiError::message(new HttpException(403, 'Unauthorized')));

        $validation = ValidationException::withMessages(['email' => ['Credenciais não constam em nosso registro.']]);
        $this->assertSame($validation->getMessage(), ApiError::message($validation));
    }

    public function test_hides_messages_of_internal_exceptions(): void
    {
        $query = new QueryException(
            'mysql',
            'select * from users where id = ?',
            [1],
            new PDOException('SQLSTATE[42S02]: Base table or view not found: 1146 Table users')
        );

        $internal = [
            $query,
            new PDOException('SQLSTATE[HY000] [2002] Connection refused'),
            new TypeError('Argument #1 must be of type string, null given in /var/www/app/Foo.php'),
            new RuntimeException('/var/www/html/storage/app/secret.txt not readable'),
            (new ModelNotFoundException)->setModel('App\\Models\\User', [1]),
        ];

        foreach ($internal as $exception) {
            $this->assertSame(ApiError::GENERIC_MESSAGE, ApiError::message($exception), $exception::class);
        }
    }
}
