<?php

use App\Enums\ScheduleLevel;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DOMAIN = 'deltaclass.com.br';

    private const KEEP_COURSES = ['Trade Fácil', 'Grupo Opções', 'Leilão de Fechamento'];

    /** O que for criado depois desta data não é tocado. */
    private const CUTOFF = '2026-12-04 00:00:00';

    /**
     * Apaga, só na empresa do domínio deltaclass.com.br:
     *
     *  - os cursos que não estão em KEEP_COURSES, com certificados, progresso,
     *    comentários, avaliações, agendamentos, vínculos com turmas e os módulos
     *    (tópicos e aulas) usados somente por eles;
     *  - os produtos já excluídos pelo painel (ex.: "Curso avançado de Trade"), com
     *    pedidos, pagamentos, reembolsos, comissões, assinaturas e acessos deles.
     *
     * Produtos ativos ou inativos, turmas, matrículas (team_users), alunos, vídeos,
     * documentos e anexos ficam. Pedido que também tem produto mantido perde só o
     * item apagado. É irreversível: faça backup antes.
     */
    public function up(): void
    {
        $companyId = DB::table('companies')->where('domain', self::DOMAIN)->value('id');

        if (! $companyId) {
            return;
        }

        $courses = DB::table('courses')->where('company_id', $companyId)->get(['id', 'name', 'created_at']);
        $kept = $courses->filter(fn ($course) => in_array(trim($course->name), self::KEEP_COURSES, true));

        // Se um nome mudou, para tudo em vez de apagar um curso que deveria ficar.
        $missing = array_diff(self::KEEP_COURSES, $kept->map(fn ($course) => trim($course->name))->all());

        if ($missing !== []) {
            throw new RuntimeException('Cursos a manter não encontrados: '.implode(', ', $missing).'. Nada foi apagado.');
        }

        $courseIds = $courses
            ->whereNotIn('id', $kept->pluck('id'))
            ->where('created_at', '<', self::CUTOFF)
            ->pluck('id');

        $productIds = DB::table('store_products')
            ->where('company_id', $companyId)
            ->whereNotNull('deleted_at')
            ->pluck('id');

        DB::transaction(function () use ($courseIds, $productIds) {
            $this->deleteProducts($productIds->all());
            $this->deleteCourses($courseIds->all());
        });
    }

    public function down(): void
    {
        // Irreversível: os registros apagados não são recriados.
    }

    private function deleteProducts(array $productIds): void
    {
        $orderIds = DB::table('order_items')->whereIn('store_product_id', $productIds)->pluck('order_id')->unique();
        $mixedIds = DB::table('order_items')
            ->whereIn('order_id', $orderIds)
            ->whereNotIn('store_product_id', $productIds)
            ->pluck('order_id');
        $orderIds = $orderIds->diff($mixedIds)->values();

        $subscriptionIds = DB::table('subscriptions')->whereIn('store_product_id', $productIds)->pluck('id');
        $paymentIds = DB::table('payments')->whereIn('order_id', $orderIds)->pluck('id');

        DB::table('payment_events')->whereIn('payment_id', $paymentIds)->delete();
        DB::table('refunds')->whereIn('payment_id', $paymentIds)->delete();
        DB::table('seller_commissions')->whereIn('order_id', $orderIds)->delete();
        DB::table('order_events')->whereIn('order_id', $orderIds)->delete();
        DB::table('payments')->whereIn('id', $paymentIds)->delete();

        DB::table('access_grants')->where('source_type', 'order')->whereIn('source_id', $orderIds)->delete();
        DB::table('access_grants')->where('source_type', 'subscription')->whereIn('source_id', $subscriptionIds)->delete();

        DB::table('order_items')->whereIn('store_product_id', $productIds)->delete();
        DB::table('orders')->whereIn('id', $orderIds)->delete();

        DB::table('orders')->whereIn('subscription_id', $subscriptionIds)->update(['subscription_id' => null]);
        DB::table('subscriptions')->whereIn('id', $subscriptionIds)->delete();

        DB::table('coupon_store_products')->whereIn('store_product_id', $productIds)->delete();
        DB::table('store_product_module_drips')->whereIn('store_product_id', $productIds)->delete();
        DB::table('store_product_teams')->whereIn('store_product_id', $productIds)->delete();
        DB::table('store_products')->whereIn('id', $productIds)->delete();
    }

    private function deleteCourses(array $courseIds): void
    {
        // Só os módulos que nenhum curso mantido usa.
        $moduleIds = DB::table('course_modules')->whereIn('course_id', $courseIds)->pluck('module_id')
            ->diff(DB::table('course_modules')->whereNotIn('course_id', $courseIds)->pluck('module_id'))
            ->values();
        $lessonIds = DB::table('lessons')->whereIn('module_id', $moduleIds)->pluck('id');

        foreach (['comments', 'ratings', 'timelines'] as $table) {
            DB::table($table)
                ->where(fn ($query) => $query
                    ->whereIn('course_id', $courseIds)
                    ->orWhereIn('module_id', $moduleIds)
                    ->orWhereIn('lesson_id', $lessonIds))
                ->delete();
        }

        DB::table('video_progresses')
            ->where(fn ($query) => $query->whereIn('course_id', $courseIds)->orWhereIn('lesson_id', $lessonIds))
            ->delete();
        DB::table('student_lesson_progress')
            ->where(fn ($query) => $query
                ->whereIn('course_id', $courseIds)
                ->orWhereIn('module_id', $moduleIds)
                ->orWhereIn('lesson_id', $lessonIds))
            ->delete();
        DB::table('course_completions')->whereIn('course_id', $courseIds)->delete();

        $certificateIds = DB::table('certificates')->whereIn('course_id', $courseIds)->pluck('id');
        DB::table('certificate_users')->whereIn('certificate_id', $certificateIds)->delete();
        DB::table('certificates')->whereIn('id', $certificateIds)->delete();

        foreach ([
            [ScheduleLevel::Course, $courseIds],
            [ScheduleLevel::Module, $moduleIds],
            [ScheduleLevel::Lesson, $lessonIds],
        ] as [$level, $ids]) {
            DB::table('schedules')->where('schedulable_type', $level->value)->whereIn('schedulable_id', $ids)->delete();
        }

        DB::table('lesson_attachments')->whereIn('lesson_id', $lessonIds)->delete();
        DB::table('lessons')->whereIn('required_lesson_id', $lessonIds)->update(['required_lesson_id' => null]);
        DB::table('lessons')->whereIn('id', $lessonIds)->update(['required_lesson_id' => null]);
        DB::table('lessons')->whereIn('id', $lessonIds)->delete();
        DB::table('topics')->whereIn('module_id', $moduleIds)->delete();
        DB::table('course_modules')->whereIn('course_id', $courseIds)->delete();
        DB::table('store_product_module_drips')->whereIn('module_id', $moduleIds)->delete();
        DB::table('modules')->whereIn('id', $moduleIds)->delete();

        DB::table('team_courses')->whereIn('course_id', $courseIds)->delete();
        // Produto que fica não pode continuar apontando para um curso apagado.
        DB::table('store_products')->whereIn('course_id', $courseIds)->update(['course_id' => null]);
        DB::table('courses')->whereIn('id', $courseIds)->delete();
    }
};
