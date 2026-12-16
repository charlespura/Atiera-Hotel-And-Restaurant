import { control, type ChatbotContext } from './context';

/** Suggests the slash commands while a question starting with "/" is typed. */
export function bindCommandAutocomplete(ctx: ChatbotContext) {
    const { scope } = ctx;
    const { userInput } = ctx.el;

    // ==================== COMMAND AUTOCOMPLETE ====================

    const input = userInput;
    const list = control('commandList');
    const haskCommands = ['/request_shift'];

    input.addEventListener('input', () => {
        const value = input.value;

        if (value.startsWith('/')) {
            const filtered = haskCommands.filter((cmd) =>
                cmd.startsWith(value),
            );

            list.innerHTML = '';

            if (filtered.length > 0) {
                filtered.forEach((cmd) => {
                    const li = document.createElement('li');
                    li.textContent = cmd;
                    li.className = 'px-3 py-2 cursor-pointer hover:bg-gray-700';

                    li.addEventListener('click', () => {
                        input.value = cmd + ' ';
                        list.style.display = 'none';
                        input.focus();
                    });

                    list.appendChild(li);
                });
                list.style.display = 'block';
            } else {
                list.style.display = 'none';
            }
        } else {
            list.style.display = 'none';
        }
    });

    document.addEventListener(
        'click',
        (e) => {
            if (!(e.target instanceof Node)) return;
            if (!input.contains(e.target) && !list.contains(e.target)) {
                list.style.display = 'none';
            }
        },
        { signal: scope.signal },
    );
}
