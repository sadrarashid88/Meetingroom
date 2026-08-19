// Shared popup helpers: every message in the app (server flash messages,
// client-side validation errors, delete confirmations) goes through one of
// these two functions instead of the native alert()/confirm() dialogs.
(function () {
    function getStack() {
        var stack = document.getElementById('toast_stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'toast_stack';
            stack.className = 'toast-stack';
            document.body.appendChild(stack);
        }
        return stack;
    }

    window.showToast = function showToast(message, type) {
        type = type === 'error' ? 'error' : 'success';
        var stack = getStack();

        var toast = document.createElement('div');
        toast.className = 'toast ' + type;

        var text = document.createElement('span');
        text.textContent = message;

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'toast-close';
        closeBtn.setAttribute('aria-label', 'بستن');
        closeBtn.textContent = '\u00D7';

        toast.appendChild(text);
        toast.appendChild(closeBtn);
        stack.appendChild(toast);

        var timer = setTimeout(function () { dismiss(); }, 5000);

        function dismiss() {
            clearTimeout(timer);
            if (!toast.parentNode) {
                return;
            }
            toast.classList.add('leaving');
            setTimeout(function () { toast.remove(); }, 180);
        }

        closeBtn.addEventListener('click', dismiss);
    };

    // Promise-based popup confirm, used instead of window.confirm().
    window.showConfirm = function showConfirm(message) {
        return new Promise(function (resolve) {
            var backdrop = document.getElementById('confirm_modal');
            var textEl = document.getElementById('confirm_modal_text');
            var yesBtn = document.getElementById('confirm_modal_yes');
            var noBtn = document.getElementById('confirm_modal_no');

            if (!backdrop || !textEl || !yesBtn || !noBtn) {
                // Popup markup missing on this page — fail safe to "no".
                resolve(false);
                return;
            }

            textEl.textContent = message;
            backdrop.hidden = false;

            function cleanup(result) {
                backdrop.hidden = true;
                yesBtn.removeEventListener('click', onYes);
                noBtn.removeEventListener('click', onNo);
                backdrop.removeEventListener('click', onBackdrop);
                resolve(result);
            }

            function onYes() { cleanup(true); }
            function onNo() { cleanup(false); }
            function onBackdrop(event) {
                if (event.target === backdrop) {
                    cleanup(false);
                }
            }

            yesBtn.addEventListener('click', onYes);
            noBtn.addEventListener('click', onNo);
            backdrop.addEventListener('click', onBackdrop);
        });
    };
}());
