<?php

namespace Tests\Feature;

use App\Enums\AccessGrantSource;
use App\Enums\GeneralStatus;
use App\Models\Course;
use App\Models\StoreProduct;
use App\Models\Team;
use App\Services\EnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenant;
use Tests\TestCase;

class StoreProductCourseSyncTest extends TestCase
{
    use BuildsTenant, RefreshDatabase;

    private Course $first;

    private Course $second;

    private Team $team;

    private StoreProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTenant();

        $this->first = $this->course();
        $this->second = $this->course();
        $this->team = $this->team($this->first, $this->second);

        $this->product = StoreProduct::factory()->create([
            'company_id' => $this->company->id,
            'course_id' => $this->first->id,
        ]);
        $this->product->teams()->attach($this->team->id, [
            'company_id' => $this->company->id,
            'status' => GeneralStatus::Active->value,
        ]);
    }

    public function test_purchase_does_not_put_back_a_course_removed_from_the_team(): void
    {
        // Dado antigo: o curso principal já não está na turma.
        $this->team->courses()->detach($this->first->id);

        app(EnrollmentService::class)->grantAccess(
            $this->student->id,
            $this->product,
            now(),
            AccessGrantSource::Order->value,
            1,
        );

        $this->assertSame([$this->second->id], $this->team->courses()->pluck('courses.id')->all());
        $this->assertDatabaseHas('team_users', [
            'team_id' => $this->team->id,
            'user_id' => $this->student->id,
            'status' => GeneralStatus::Active->value,
        ]);
    }

    public function test_removing_the_main_course_from_the_team_moves_the_product_to_another(): void
    {
        $this->detachFromTeam($this->first);

        $this->assertEquals($this->second->id, $this->product->fresh()->course_id);
    }

    public function test_product_keeps_its_main_course_while_a_team_still_has_it(): void
    {
        $this->product->update(['course_id' => $this->second->id]);

        $this->attachToTeam($this->course());

        $this->assertEquals($this->second->id, $this->product->fresh()->course_id);
    }

    public function test_product_follows_a_team_that_loses_and_regains_courses(): void
    {
        $this->detachFromTeam($this->first);
        $this->detachFromTeam($this->second);

        $this->assertNull($this->product->fresh()->course_id);

        $this->attachToTeam($this->second);

        $this->assertEquals($this->second->id, $this->product->fresh()->course_id);
    }

    public function test_changing_the_product_teams_updates_the_main_course(): void
    {
        $other = $this->course();
        $otherTeam = $this->team($other);

        $this->withToken($this->apiLogin($this->admin))
            ->putJson("/api/v1/admin/store-products/{$this->product->id}", [
                'team_ids' => [$otherTeam->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.course_id', $other->id);

        $this->assertEquals($other->id, $this->product->fresh()->course_id);
    }

    private function course(): Course
    {
        return Course::factory()->create(['company_id' => $this->company->id]);
    }

    private function team(Course ...$courses): Team
    {
        $team = Team::factory()->create([
            'company_id' => $this->company->id,
            'status' => GeneralStatus::Active->value,
        ]);

        foreach ($courses as $course) {
            $team->courses()->attach($course->id, [
                'company_id' => $this->company->id,
                'status' => GeneralStatus::Active->value,
            ]);
        }

        return $team;
    }

    private function attachToTeam(Course $course): void
    {
        $this->withToken($this->apiLogin($this->admin))
            ->postJson("/api/v1/admin/teams/{$this->team->id}/courses", ['course_id' => $course->id])
            ->assertSuccessful();
    }

    private function detachFromTeam(Course $course): void
    {
        $this->withToken($this->apiLogin($this->admin))
            ->deleteJson("/api/v1/admin/teams/{$this->team->id}/courses/{$course->id}")
            ->assertSuccessful();
    }
}
