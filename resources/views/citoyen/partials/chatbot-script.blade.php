<style>
    .pharma-ai-message.typing { opacity: .7; font-style: italic; }
    .pharma-ai-message.error  { opacity: .9; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const CHAT_URL = @json(route('chatbot.send'));
    const REQUEST_TIMEOUT_MS = 60000;

    const launcher = document.getElementById('pharmaAiLauncher');
    const chatWindow = document.getElementById('pharmaAiWindow');
    const closeButton = document.getElementById('pharmaAiClose');
    const expandButton = document.getElementById('pharmaAiExpand');

    const form = document.getElementById('pharmaAiForm');
    const input = document.getElementById('pharmaAiInput');
    const messages = document.getElementById('pharmaAiMessages');
    const sendButton = form ? form.querySelector('button[type="submit"]') : null;

    if (!launcher || !chatWindow || !closeButton) {
        return;
    }

    let isSending = false;

    // ---------------------------------------------------------------
    // Ouverture / fermeture / agrandissement
    // ---------------------------------------------------------------
    function openChat() {
        chatWindow.classList.add('open');
        chatWindow.setAttribute('aria-hidden', 'false');
        launcher.setAttribute('aria-expanded', 'true');

        if (input) input.focus();
    }

    function closeChat() {
        chatWindow.classList.remove('open');
        chatWindow.setAttribute('aria-hidden', 'true');
        launcher.setAttribute('aria-expanded', 'false');

        launcher.focus();
    }

    launcher.addEventListener('click', function () {
        if (chatWindow.classList.contains('open')) {
            closeChat();
        } else {
            openChat();
        }
    });

    closeButton.addEventListener('click', closeChat);

    if (expandButton) {
        expandButton.addEventListener('click', function () {
            const expanded = chatWindow.classList.toggle('expanded');
            const icon = expandButton.querySelector('i');

            icon.className = expanded
                ? 'bi bi-arrows-angle-contract'
                : 'bi bi-arrows-angle-expand';

            expandButton.setAttribute(
                'aria-label',
                expanded ? 'Réduire l’assistant' : 'Agrandir l’assistant'
            );

            if (messages) messages.scrollTop = messages.scrollHeight;
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && chatWindow.classList.contains('open')) {
            closeChat();
        }
    });

    // ---------------------------------------------------------------
    // Affichage des messages (sans innerHTML : pas de risque XSS)
    // ---------------------------------------------------------------
    // Rend le texte brut + **gras** + puces, retours à la ligne en <br>.
    function renderText(container, text) {
        container.textContent = '';

        const lines = String(text).split('\n');

        lines.forEach(function (rawLine, index) {
            const line = rawLine.replace(/^\s*[*\-]\s+/, '• ');

            line.split(/(\*\*[^*]+\*\*)/g).forEach(function (part) {
                if (/^\*\*[^*]+\*\*$/.test(part)) {
                    const strong = document.createElement('strong');
                    strong.textContent = part.slice(2, -2);
                    container.appendChild(strong);
                } else if (part) {
                    container.appendChild(document.createTextNode(part));
                }
            });

            if (index < lines.length - 1) {
                container.appendChild(document.createElement('br'));
            }
        });
    }

    function addMessage(text, type) {
        const message = document.createElement('div');
        message.className = 'pharma-ai-message ' + type;
        renderText(message, text);

        messages.appendChild(message);
        messages.scrollTop = messages.scrollHeight;

        return message;
    }

    function setSending(state) {
        isSending = state;

        if (input) input.disabled = state;
        if (sendButton) sendButton.disabled = state;
    }

    // ---------------------------------------------------------------
    // Envoi au serveur
    // ---------------------------------------------------------------
    async function sendToServer(text) {
        const csrf = document.querySelector('meta[name="csrf-token"]');
        const controller = new AbortController();
        const timer = setTimeout(function () { controller.abort(); }, REQUEST_TIMEOUT_MS);

        try {
            const response = await fetch(CHAT_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
                },
                body: JSON.stringify({ message: text }),
                signal: controller.signal
            });

            if (response.status === 419) {
                return { text: 'Votre session a expiré. Rechargez la page puis réessayez.', type: 'error' };
            }

            if (response.status === 429) {
                return { text: 'Trop de messages envoyés. Patientez une minute avant de réessayer.', type: 'error' };
            }

            let data = null;
            try {
                data = await response.json();
            } catch (e) {
                data = null;
            }

            if (response.status === 422) {
                const firstError = data && data.errors
                    ? Object.values(data.errors)[0][0]
                    : 'Message invalide.';
                return { text: firstError, type: 'error' };
            }

            if (!response.ok || !data || typeof data.reply !== 'string') {
                return { text: 'Une erreur est survenue. Veuillez réessayer.', type: 'error' };
            }

            return { text: data.reply, type: data.success === false ? 'error' : 'bot' };

        } catch (error) {
            if (error.name === 'AbortError') {
                return { text: 'La réponse prend trop de temps. Veuillez réessayer.', type: 'error' };
            }

            return { text: 'Impossible de contacter le serveur. Vérifiez votre connexion.', type: 'error' };

        } finally {
            clearTimeout(timer);
        }
    }

    if (form && input && messages) {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();

            const text = input.value.trim();
            if (!text || isSending) return;

            addMessage(text, 'user');
            input.value = '';

            setSending(true);
            const typing = addMessage('PharmaFind écrit…', 'bot typing');

            const result = await sendToServer(text);

            typing.remove();
            addMessage(result.text, 'bot' + (result.type === 'error' ? ' error' : ''));

            setSending(false);
            input.focus();
        });
    }
});
</script>