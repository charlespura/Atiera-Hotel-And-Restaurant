<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr2MyLearningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }

        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    public function test_employee_sees_their_learning_data_rates_present_sessions_and_cannot_view_another_certificate(): void
    {
        $employeeUser = User::findOrFail('user-employee');
        $employeeId = DB::table('employees')->where('user_id', $employeeUser->user_id)->value('employee_id');
        $managerId = DB::table('employees')->where('user_id', 'user-manager')->value('employee_id');
        $this->assertNotEmpty($employeeId);
        $this->assertNotEmpty($managerId);

        $courseId = (string) Str::uuid();
        DB::table('courses')->insert(['course_id' => $courseId, 'title' => 'My learning workflow course', 'status' => 'Published']);
        $enrollmentId = (string) Str::uuid();
        DB::table('course_enrollments')->insert([
            'enrollment_id' => $enrollmentId, 'course_id' => $courseId, 'employee_id' => $employeeId,
            'status' => 'Completed', 'score' => 90, 'completed_at' => now(), 'certificate_no' => 'CERT-2099-90001',
        ]);
        $otherEnrollmentId = (string) Str::uuid();
        DB::table('course_enrollments')->insert([
            'enrollment_id' => $otherEnrollmentId, 'course_id' => $courseId, 'employee_id' => $managerId,
            'status' => 'Completed', 'score' => 95, 'completed_at' => now(), 'certificate_no' => 'CERT-2099-90002',
        ]);
        $sessionId = (string) Str::uuid();
        DB::table('training_sessions')->insert([
            'session_id' => $sessionId, 'title' => 'My learning workflow session', 'starts_at' => now()->subDay(),
            'ends_at' => now()->subDay()->addHour(), 'status' => 'Completed',
        ]);
        DB::table('training_participants')->insert(['session_id' => $sessionId, 'employee_id' => $employeeId, 'attendance' => 'Present']);

        $this->actingAs($employeeUser)->get('/hr2/learning/my-learning')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/learning/my-learning')
                ->where('enrollments.0.enrollment_id', $enrollmentId)
                ->where('sessions', fn ($sessions) => $sessions->contains(fn (array $session) => $session['session_id'] === $sessionId))
                ->where('certificate', null));
        $this->get('/hr2/learning/my-learning?cert='.$enrollmentId)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('certificate.certificate_no', 'CERT-2099-90001'));
        $this->get('/hr2/learning/my-learning?cert='.$otherEnrollmentId)->assertForbidden();

        $this->post('/hr2/learning/my-learning', ['session_id' => $sessionId, 'rating' => 5, 'feedback' => str_repeat('x', 1005)])
            ->assertSessionHas('success', 'Thanks for your feedback.');
        $this->assertDatabaseHas('training_participants', [
            'session_id' => $sessionId, 'employee_id' => $employeeId, 'rating' => 5, 'feedback' => str_repeat('x', 1000),
        ]);
        $this->post('/hr2/learning/my-learning', ['session_id' => $sessionId, 'rating' => 6, 'feedback' => 'invalid'])
            ->assertSessionHasErrors('rating');
        $this->assertDatabaseHas('training_participants', ['session_id' => $sessionId, 'employee_id' => $employeeId, 'rating' => 5]);
    }

    public function test_course_catalog_hides_unpublished_courses_and_enrolled_employee_can_pass_the_quiz(): void
    {
        $employee = User::findOrFail('user-employee');
        $admin = User::findOrFail('user-admin');
        $employeeId = DB::table('employees')->where('user_id', $employee->user_id)->value('employee_id');
        $publishedId = (string) Str::uuid();
        $draftId = (string) Str::uuid();
        DB::table('courses')->insert([
            ['course_id' => $publishedId, 'title' => 'Published learning test', 'status' => 'Published', 'passing_score' => 70],
            ['course_id' => $draftId, 'title' => 'Draft learning test', 'status' => 'Draft', 'passing_score' => 70],
        ]);
        $questionId = (string) Str::uuid();
        DB::table('course_questions')->insert([
            'question_id' => $questionId, 'course_id' => $publishedId, 'question' => 'Which answer is correct?',
            'choices' => json_encode(['Wrong', 'Correct']), 'correct_index' => 1,
        ]);
        $lessonId = (string) Str::uuid();
        DB::table('course_lessons')->insert([
            'lesson_id' => $lessonId, 'course_id' => $publishedId, 'title' => 'Test lesson', 'content' => 'Lesson content',
        ]);

        $this->actingAs($employee)->get('/hr2/learning/courses')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/learning/courses')
                ->where('courses', fn ($courses) => $courses->contains(fn (array $course) => $course['course_id'] === $publishedId)
                    && ! $courses->contains(fn (array $course) => $course['course_id'] === $draftId)));
        $this->get('/hr2/learning/course?id='.$publishedId)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/learning/course')
                ->where('lessons.0.lesson_id', $lessonId)->has('questions', 0));

        $this->post('/hr2/learning/courses', ['action' => 'enroll', 'course_id' => $publishedId])
            ->assertRedirect('/hr2/learning/course?id='.$publishedId);
        $this->get('/hr2/learning/course?id='.$publishedId)
            ->assertInertia(fn (AssertableInertia $page) => $page->has('questions', 1)
                ->where('questions.0.choices.1', 'Correct')->missing('questions.0.correct_index'));
        $this->post('/hr2/learning/course?id='.$publishedId, ['action' => 'submit_quiz', 'answer' => [$questionId => 1]])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('course_enrollments', [
            'course_id' => $publishedId, 'employee_id' => $employeeId, 'status' => 'Completed', 'score' => 100, 'attempts' => 1,
        ]);

        $this->actingAs($admin)->get('/hr2/learning/courses')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('courses', fn ($courses) => $courses->contains(fn (array $course) => $course['course_id'] === $draftId)));
        $this->post('/hr2/learning/courses', [
            'action' => 'save', 'title' => 'Course created by manager', 'description' => '', 'category' => 'General',
            'passing_score' => 70, 'status' => 'Draft', 'is_mandatory' => false,
        ])->assertRedirect();
        $this->assertDatabaseHas('courses', ['title' => 'Course created by manager', 'status' => 'Draft']);
    }
}
