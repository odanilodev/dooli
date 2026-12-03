<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DeleteTestCoursesAndProductsTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private function insert(string $table, array $data): int
    {
        if (Schema::hasColumn($table, 'status')) {
            $data += ['status' => 'active'];
        }

        return DB::table($table)->insertGetId($data + ['created_at' => '2026-11-01 00:00:00', 'updated_at' => '2026-11-01 00:00:00']);
    }

    private function course(string $name): int
    {
        return $this->insert('courses', ['company_id' => $this->company, 'name' => $name]);
    }

    private function product(string $slug, int $course, ?string $deletedAt = null): int
    {
        return $this->insert('store_products', [
            'company_id' => $this->company, 'course_id' => $course, 'title' => $slug,
            'slug' => $slug, 'price' => 1, 'deleted_at' => $deletedAt,
        ]);
    }

    private function sale(int $user, int $product): array
    {
        $order = $this->insert('orders', ['company_id' => $this->company, 'user_id' => $user, 'status' => 'paid', 'total' => 1]);
        $this->insert('order_items', ['company_id' => $this->company, 'order_id' => $order, 'store_product_id' => $product, 'quantity' => 1, 'unit_price' => 1, 'total' => 1]);
        $payment = $this->insert('payments', ['company_id' => $this->company, 'order_id' => $order, 'status' => 'paid', 'amount' => 1]);

        return [$order, $payment];
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_03_000100_delete_test_courses_and_products.php');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->insert('companies', ['name' => 'Delta', 'slug' => 'delta', 'domain' => 'deltaclass.com.br']);
    }

    public function test_deletes_test_courses_and_removed_products_only(): void
    {
        $keep = $this->course('Trade Fácil');
        $this->course('Grupo Opções');
        $this->course('Leilão de Fechamento');
        $test = $this->course('teste');

        $exclusive = $this->insert('modules', ['company_id' => $this->company, 'name' => 'só teste']);
        $shared = $this->insert('modules', ['company_id' => $this->company, 'name' => 'compartilhado']);

        foreach ([[$test, $exclusive], [$test, $shared], [$keep, $shared]] as [$course, $module]) {
            $this->insert('course_modules', ['company_id' => $this->company, 'course_id' => $course, 'module_id' => $module]);
        }

        $this->insert('certificates', ['company_id' => $this->company, 'course_id' => $test, 'name' => 'c', 'title' => 'c']);

        $removed = $this->product('avancado', $test, '2026-11-02 00:00:00');
        $active = $this->product('trade-facil', $test);

        $type = $this->insert('user_types', ['company_id' => $this->company, 'name' => 'Aluno']);
        $user = $this->insert('users', ['company_id' => $this->company, 'user_type_id' => $type, 'name' => 'a', 'email' => 'a@a.test', 'username' => 'a', 'password' => 'x']);

        [$testOrder, $testPayment] = $this->sale($user, $removed);
        [$realOrder, $realPayment] = $this->sale($user, $active);

        $this->migration()->up();

        $this->assertDatabaseMissing('courses', ['id' => $test]);
        $this->assertDatabaseCount('courses', 3);
        $this->assertDatabaseMissing('modules', ['id' => $exclusive]);
        $this->assertDatabaseHas('modules', ['id' => $shared]);
        $this->assertDatabaseCount('certificates', 0);
        $this->assertDatabaseMissing('store_products', ['id' => $removed]);
        $this->assertDatabaseHas('store_products', ['id' => $active, 'course_id' => null]);
        $this->assertDatabaseMissing('orders', ['id' => $testOrder]);
        $this->assertDatabaseMissing('payments', ['id' => $testPayment]);
        $this->assertDatabaseHas('orders', ['id' => $realOrder]);
        $this->assertDatabaseHas('payments', ['id' => $realPayment]);
    }

    public function test_deletes_nothing_when_a_course_to_keep_is_missing(): void
    {
        $this->course('Trade Fácil');
        $this->course('teste');

        try {
            $this->migration()->up();
            $this->fail('Deveria ter abortado.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('courses', 2);
        }
    }
}
