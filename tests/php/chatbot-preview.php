<?php

/** Render the real chatbot with inert demo data for README screenshots; CLI only. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__, 2) . '/app/Services/Chatbot/HrActionTools.php';
final class ChatbotScreenshotStore implements HrActionStore
{
    public function read(string $sql, array $parameters = [], bool $employees = false): array
    {
        if (str_contains($sql, 'FROM employees')) {
            return [['employee_id' => 'employee','user_id' => 'admin','department_id' => 'team','gender' => 'Male','employee_name' => 'Demo Employee']];
        }
        if (str_contains($sql, 'FROM claim_event_types')) {
            return [['event_type_id' => 'event','event_name' => 'Test Transport']];
        }
        if (str_contains($sql, 'FROM currencies')) {
            return [['currency_code' => 'PHP']];
        }
        return [];
    }
    public function write(string $sql, array $parameters = []): int
    {
        throw new LogicException('Screenshot fixtures cannot write.');
    }
    public function transaction(callable $operation)
    {
        throw new LogicException('Screenshot fixtures cannot confirm changes.');
    }
}
session_save_path(sys_get_temp_dir());
session_start();
$employeeMode = in_array('--employee', $argv, true);
$_SESSION = ['user_id' => 'admin','employee_id' => 'employee','roles' => $employeeMode ? 'Employee' : 'Admin','chatbot_csrf' => 'demo-only'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/chatbot.php';
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2) . '/public';
$_SERVER['HTTP_HOST'] = 'localhost';
$actions = new HrActionTools(new ChatbotScreenshotStore(), ['user_id' => 'admin','employee_id' => 'employee','role' => $employeeMode ? 'Employee' : 'Admin']);
$prepared = $employeeMode ? $actions->execute('prepare_claim_draft', ['event_type' => 'Test Transport','currency_code' => 'PHP','purpose' => 'Work-related transport'])
    : $actions->execute('prepare_shift', ['shift_code' => 'D','name' => 'Day Shift','start_time' => '09:00','end_time' => '18:00','break_minutes' => 60,'overnight' => false]);
$question = $employeeMode ? 'Create my reimbursement draft for Test Transport, PHP, for work-related transport.' : 'Create Shift D, Day Shift, 09:00–18:00, 60-minute break, not overnight.';
$data = ['reply' => "Review this change, then select Confirm to apply it.\n\n".$prepared['summary'],'provider' => 'system','intent' => 'action_preview',
    'checked_at' => '2026-11-13T17:26:38+08:00','pending_action' => ['token' => str_repeat('a', 32),'expires_at' => time() + 600,'summary' => $prepared['summary']]];
$chatbotPartial = true;
ob_start();
require dirname(__DIR__, 2) . '/resources/views/components/chatbot.php';
$html = ob_get_clean();
$setup = "\ndocument.addEventListener('DOMContentLoaded', async () => {\n"
    . "await loadChatHistory(); box.inert=false; box.setAttribute('aria-hidden','false'); box.classList.add('open'); setChatExpanded(true); chatContent.textContent='';\n"
    . "document.getElementById('chatMoreQuestions').hidden=false; document.getElementById('chatMoreBtn').setAttribute('aria-expanded','true');\n"
    . "const question=document.createElement('div'); question.className='chat-bubble chat-user'; question.textContent=" . json_encode($question, JSON_HEX_TAG) . "; chatContent.appendChild(question);\n"
    . 'const answer=document.createElement(\'div\'); answer.className=\'chat-bubble chat-bot\'; renderChatAnswer(answer,'.json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP).'); chatContent.appendChild(answer);'
    . "\ndocument.getElementById('chatStatus').textContent='Demo data · No HR records are changed'; document.documentElement.dataset.previewReady='true';\n});\n";
$html = str_replace('// ==================== INITIALIZATION ====================', $setup.'// ==================== INITIALIZATION ====================', $html);
$html = str_replace($chatbotBasePath.'/picture/logo2.png', 'file://'.dirname(__DIR__, 2) . '/public/picture/logo2.png', $html);
echo '<!doctype html><html lang="en" class="dark" data-theme="dark"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ATIERAbot preview — demo data</title>';
foreach (require dirname(__DIR__, 2) . '/config/assets.php' as $asset) {
    if (substr($asset, -4) === '.css') {
        echo '<link rel="stylesheet" href="file://'.dirname(__DIR__, 2) . '/public'.$asset.'">';
    }
}
echo '<style>body{margin:0;background:#0f172a;font-family:Arial,sans-serif}.preview-caption{position:fixed;top:24px;left:28px;color:#cbd5e1;font-size:15px;max-width:280px}#chatbotBox{transition:none!important}.chat-toggle-container{display:none!important}</style>';
echo '<script>localStorage.setItem("wakeWordEnabled","false"); window.fetch=async function(url){if(String(url).includes("get_chat_history"))return {ok:true,json:async()=>[]};throw Error("Inert screenshot fixture: no requests allowed")};</script></head><body><div class="preview-caption"><strong>ATIERAbot · Role-based HR actions</strong><p>Actual chatbot component with demo data. Review the exact change before confirming.</p></div>';
echo $html . '</body></html>';
session_write_close();
