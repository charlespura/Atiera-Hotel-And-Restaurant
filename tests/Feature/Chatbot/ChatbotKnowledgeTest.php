<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\KnowledgeRetriever;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-knowledge.php.

function knowledge_expect(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotKnowledgeTest extends TestCase
{
    public function test_chatbot_knowledge_checks(): void
    {
        $directory = sys_get_temp_dir().'/hr3-knowledge-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        mkdir($directory.'/nested', 0700);
        try {
            file_put_contents($directory.'/leave.md', "# Leave requests\nSource: /include/system-help.php\n\n## Submit leave\n\nCheck your leave balance before submitting a leave request. Attach documents if required.\n\n## Approvals\n\nView pending leave requests and their approval status.\n");
            file_put_contents($directory.'/nested/claims.txt', "# Claims reimbursement\n\nCreate an expense claim and upload receipts before submitting the claim.\n");
            file_put_contents($directory.'/README.md', "# Hidden maintenance\nNever retrieve hiddenmaintenancetoken.\n");
            file_put_contents($directory.'/.hidden.md', "# Private\nNever retrieve hiddenprivatetoken.\n");
            file_put_contents($directory.'/not-a-document.php', 'forbiddenexecutabletoken');
            file_put_contents($directory.'/unsafe.md', "# Unsafe citation\nSource: https://external.invalid/policy\n\nCitationfixturetoken is documented locally.\n");
            file_put_contents($directory.'/sample.md', "# Overtime policy\nStatus: sample\n\n## Rates\n\nSamplepolicytoken overtime premium pay applies after eight hours.\n");
            file_put_contents($directory.'/bogus.md', "# Bogus status\nStatus: official-trust-me\n\nBogusstatustoken text.\n");
            file_put_contents($directory.'/rest.md', "# Rest day rules\n\nEvery employee receives one rest day off each week.\n");
            file_put_contents($directory.'/long.md', "# Long handbook\n\n".str_repeat('longfixturetoken example content. ', 180));

            $retriever = new KnowledgeRetriever($directory);
            $leave = $retriever->search('How do I submit leave requests?', 1);
            knowledge_expect(count($leave) === 1, 'A relevant leave section should be retrieved.');
            knowledge_expect(strpos($leave[0]['title'], 'Submit leave') !== false, 'Title matching should rank submission guidance first.');
            knowledge_expect($leave[0]['source'] === '/include/system-help.php', 'The internal source citation should be preserved.');
            knowledge_expect(array_keys($leave[0]) === ['id', 'title', 'content', 'source', 'status'], 'Only public retrieval fields should be returned.');
            knowledge_expect($leave === $retriever->search('How do I submit leave requests?', 1), 'IDs and search ordering should be deterministic.');

            $claims = $retriever->search('reimbursements receipts', 1);
            knowledge_expect(count($claims) === 1 && strpos($claims[0]['title'], 'Claims') !== false, 'Nested text files and domain word normalization should work.');
            knowledge_expect($claims[0]['source'] === 'resources/chatbot/knowledge/nested/claims.txt', 'Unpublished documents should carry a local file reference.');
            knowledge_expect($retriever->search('astronauts intergalactic') === [], 'No matching words should return no evidence.');
            knowledge_expect($retriever->search('how do i') === [], 'Stopwords alone should return no evidence.');
            knowledge_expect($retriever->search('hiddenmaintenancetoken') === [], 'Maintenance instructions should not enter the corpus.');
            knowledge_expect($retriever->search('hiddenprivatetoken') === [], 'Hidden files should not enter the corpus.');
            knowledge_expect($retriever->search('forbiddenexecutabletoken') === [], 'Executable files should not enter the corpus.');
            knowledge_expect($retriever->search('leave', 0) === [], 'An empty result limit should be honored.');
            knowledge_expect((new KnowledgeRetriever($directory.'/missing'))->search('leave') === [], 'A missing collection should degrade to no evidence.');

            knowledge_expect($leave[0]['status'] === 'guide', 'Documents without a Status line are workflow guides.');
            $sample = $retriever->search('samplepolicytoken', 1);
            knowledge_expect($sample[0]['status'] === 'sample', 'A declared sample policy must keep its status.');
            knowledge_expect(strpos($sample[0]['content'], 'Status:') === false, 'Status metadata must not appear as policy text.');
            knowledge_expect($retriever->search('bogusstatustoken', 1)[0]['status'] === 'draft', 'Unknown statuses must never be treated as approved.');
            $tagalog = $retriever->search('kailan ang pahinga ko', 1);
            knowledge_expect(count($tagalog) === 1 && strpos($tagalog[0]['title'], 'Rest day') !== false, 'Tagalog synonyms should reach the matching English guidance.');
            $overtime = $retriever->search('may OT pay ba?', 1);
            knowledge_expect(count($overtime) === 1 && $overtime[0]['status'] === 'sample', 'Abbreviations such as OT should expand to overtime.');

            $unsafe = $retriever->search('citationfixturetoken', 1);
            knowledge_expect($unsafe[0]['source'] === 'resources/chatbot/knowledge/unsafe.md', 'Documents cannot inject external citation links.');
            $long = $retriever->search('longfixturetoken', 8);
            knowledge_expect(count($long) > 1, 'Large documents should be split into multiple context chunks.');
            foreach ($long as $chunk) {
                knowledge_expect(strlen($chunk['content']) <= 1600, 'Context chunks should be bounded.');
            }

            $seed = new KnowledgeRetriever(resource_path('chatbot/knowledge'));
            $timesheet = $seed->search('How do I export a timesheet report?', 1);
            knowledge_expect(count($timesheet) === 1 && strpos($timesheet[0]['title'], 'Timesheet') !== false, 'The shipped guidance should retrieve the relevant workflow.');
            knowledge_expect(strpos($timesheet[0]['content'], 'Excel') !== false, 'The shipped answer evidence should contain the documented export formats.');
            echo "Chatbot knowledge retrieval checks passed.\n";
        } finally {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($directory);
        }

        $this->addToAssertionCount(1);
    }
}
