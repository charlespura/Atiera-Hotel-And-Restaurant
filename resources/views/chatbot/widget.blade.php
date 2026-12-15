{{-- ATIERAbot, the floating assistant on every staff page. $chatbot: App\Services\Chatbot\ChatbotWidget::data(). React draws it (resources/js/components/chatbot/chatbot-widget.tsx). --}}
@php($chatbot['links'] = (object) $chatbot['links']) {{-- an empty list must still reach the script as an object --}}
@vite(['resources/js/chatbot.tsx'])
<div id="chatbot-root" data-config="{{ json_encode($chatbot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}"></div>
