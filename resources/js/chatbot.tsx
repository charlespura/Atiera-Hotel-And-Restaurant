import { createRoot } from 'react-dom/client';
import ChatbotWidget, {
    type ChatbotData,
} from '@/components/chatbot/chatbot-widget';
import '../css/chatbot.css';

// ATIERAbot lives in its own React root next to the page's, so it stays open while staff move between pages.
const host = document.getElementById('chatbot-root');
if (host?.dataset.config) {
    const data = JSON.parse(host.dataset.config) as ChatbotData;
    createRoot(host).render(<ChatbotWidget data={data} />);
}
