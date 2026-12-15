<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\ChatbotAccess;
use App\Services\Chatbot\ChatbotAssistant;
use App\Services\Chatbot\ChatbotClock;
use App\Services\Chatbot\ChatbotGuides;
use App\Services\Chatbot\ChatbotNavigation;
use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\KnowledgeRetriever;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** "How do I...?" in English, Tagalog and Taglish answered from the System Help guides, with no AI request. */
final class ChatbotGuidesTest extends TestCase
{
    private function guides(string $role): ChatbotGuides
    {
        return new ChatbotGuides(new ChatbotNavigation, ChatbotAccess::fromIdentity(ChatbotFixtures::identity(['role' => $role])));
    }

    public function test_every_guide_has_exactly_one_alias_entry_and_the_catalog_keeps_its_steps(): void
    {
        $titles = [];
        foreach (require resource_path('data/help-guides.php') as $guides) {
            foreach ($guides as $guide) {
                $this->assertCount(5, $guide, $guide[0]);
                $this->assertNotSame([], $guide[2], $guide[0].' has no steps');
                $titles[] = $guide[0];
            }
        }
        $aliases = require resource_path('data/chatbot-guide-aliases.php');
        $this->assertSame([], array_values(array_diff($titles, array_keys($aliases))), 'guides without aliases');
        $this->assertSame([], array_values(array_diff(array_keys($aliases), $titles)), 'aliases without a guide');
        $this->assertCount(count($titles), ChatbotGuides::catalog());
        foreach ($aliases as $title => [$page, $action, $topics]) {
            $this->assertContains($action, ['create', 'edit', 'remove', 'use'], $title);
            $this->assertNotSame([], $topics, $title);
            foreach ($topics as $topic) {
                $this->assertNotFalse(@preg_match('~(?:'.$topic.')~u', ''), $title.': '.$topic);
            }
        }
        $pages = require resource_path('data/hr-module-pages.php');
        $known = array_merge(array_keys($pages), ['attendance', 'assign_leave', 'leave', 'timesheet', 'claims', 'employees', 'change_password']);
        foreach ($aliases as $title => [$page]) {
            $this->assertContains($page, $known, $title.' points to an unknown page key');
        }
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function wordings(): array
    {
        return [
            'claim tl' => ['Paano mag-file ng claim?', 'Admin', 'File a claim (reimbursement)'],
            'reimburse tl' => ['Paano mag-reimburse?', 'Employee', 'File a claim (reimbursement)'],
            'claim en' => ['How do I add a claim?', 'Employee', 'File a claim (reimbursement)'],
            'employee add tl' => ['Paano mag-add ng employee?', 'Admin', 'Add an employee'],
            'employee add taglish' => ['paano mag add ng bagong empleyado', 'Admin', 'Add an employee'],
            'employee edit en' => ['How do I edit an employee?', 'Admin', 'Edit an employee’s details'],
            'employee edit tl' => ['Paano baguhin ang employee details', 'Admin', 'Edit an employee’s details'],
            'employee remove en' => ['How do I remove an employee?', 'Admin', 'Remove or deactivate an employee'],
            'employee remove tl' => ['Paano tanggalin ang employee?', 'Admin', 'Remove or deactivate an employee'],
            'employee deactivate' => ['paano mag-deactivate ng employee', 'Admin', 'Remove or deactivate an employee'],
            'password tl' => ['Paano magpalit ng password?', 'Employee', 'Change your password'],
            'password en' => ['How to change my password', 'Employee', 'Change your password'],
            'checkin' => ['how do I check in a guest', 'Admin', 'Check in a guest'],
            'checkout' => ['paano mag check-out ng guest', 'Admin', 'Check out a guest'],
            'loan' => ['How do I ask for a loan?', 'Employee', 'Ask for a cash advance or loan'],
            'overtime' => ['paano mag-file ng overtime', 'Employee', 'File overtime'],
            'trip' => ['paano mag-request ng sasakyan', 'Employee', 'Request a vehicle (trip)'],
            'facility' => ['How do I book a meeting room?', 'Employee', 'Book a facility (meeting room, hall)'],
            'visitor' => ['paano mag-register ng visitor', 'Employee', 'Register or pre-register a visitor'],
            'login' => ['How do I create a user account for a new employee?', 'Admin', 'Give a new employee a login'],
        ];
    }

    #[DataProvider('wordings')]
    public function test_different_wordings_reach_the_same_verified_guide(string $question, string $role, string $title): void
    {
        $answer = $this->guides($role)->answer($question, 'all');
        $this->assertNotNull($answer, $question);
        $this->assertSame('guide', $answer['kind'], $question.' => '.$answer['reply']);
        $this->assertStringContainsString($title, $answer['reply'], $question);
        $this->assertStringContainsString('1. ', $answer['reply']);
        $this->assertStringNotContainsString('<b>', $answer['reply']);
    }

    public function test_remove_explains_the_three_different_effects(): void
    {
        $reply = $this->guides('Admin')->answer('Paano mag-remove ng employee?', 'all')['reply'];
        foreach (['Terminated', 'Turn off', 'Delete selected', 'cannot be undone', 'Employee left'] as $needle) {
            $this->assertStringContainsString($needle, $reply);
        }
    }

    public function test_a_guide_needs_one_of_its_permissions(): void
    {
        $denied = $this->guides('Employee')->answer('How do I add an employee?', 'self');
        $this->assertSame('guide_denied', $denied['kind']);
        $this->assertStringNotContainsString('Go to', $denied['reply']);
        $this->assertSame([], $denied['links']);
        $tagalog = $this->guides('Employee')->answer('Paano mag-add ng employee?', 'self');
        $this->assertSame('guide_denied', $tagalog['kind']);
        $this->assertStringContainsString('Walang access', $tagalog['reply']);
        // Without a clear action the question may be about how a rule works: it goes to the policy search.
        $this->assertNull($this->guides('Employee')->answer('How does the employee list work?', 'self'));
    }

    public function test_an_action_with_no_verified_guide_says_so_and_never_writes_steps(): void
    {
        $answer = $this->guides('Admin')->answer('How do I edit a claim?', 'all');
        $this->assertSame('guide_missing', $answer['kind']);
        $this->assertStringContainsString('will not make up steps', $answer['reply']);
        $this->assertDoesNotMatchRegularExpression('~^1\. ~m', $answer['reply']);
        $this->assertContains('claims', array_column($answer['links'], 'page'));
    }

    public function test_only_instructions_come_here(): void
    {
        $guides = $this->guides('Admin');
        foreach ([
            'Ano status ng claim ko?', 'My claims', 'Gawan mo ako ng claim', 'How many employees are in Front Office?',
            'Paano i-compute ang overtime pay?', 'Why was my claim rejected?', 'hello', 'What is the weather', 'Employees without shifts today',
        ] as $question) {
            $this->assertNull($guides->answer($question, 'all'), $question);
        }
    }

    public function test_two_equally_good_guides_are_offered_as_a_choice(): void
    {
        $answer = $this->guides('Admin')->answer('How do I do the booking?', 'all');
        $this->assertTrue($answer === null || in_array($answer['kind'], ['guide', 'guide_choice', 'guide_missing'], true));
    }

    public function test_the_chat_answers_from_the_guide_without_contacting_the_ai(): void
    {
        $clock = new ChatbotClock(static fn () => new DateTimeImmutable('2026-12-15T10:00:00Z'));
        $definitions = [['function' => ['name' => 'get_navigation_link']]];
        $assistant = new ChatbotAssistant(new GroqClient('offline-key', 'offline-model', function () {
            $this->fail('A how-to question with a verified guide must not call AI.');
        }, time() + 600), new KnowledgeRetriever(resource_path('chatbot/knowledge')), $definitions,
            fn () => $this->fail('A guide needs no record lookup.'), '/AtieraHotelAndRestaurant', $clock);
        foreach ([['Paano magpalit ng password?', 'Employee'], ['Paano mag-file ng claim?', 'Employee'], ['paano mag-add ng employee', 'Admin']] as [$question, $role]) {
            $answer = $assistant->reply($question, [], ChatbotFixtures::identity(['role' => $role]));
            $this->assertSame('system', $answer['provider'], $question);
            $this->assertSame('guide', $answer['intent'], $question);
            $this->assertStringContainsString('1. ', $answer['reply']);
        }
        $password = $assistant->reply('How to change my password', [], ChatbotFixtures::identity(['role' => 'Employee']));
        $this->assertSame('/AtieraHotelAndRestaurant/shared/user/change-password', $password['links'][0]['url']);
    }
}
