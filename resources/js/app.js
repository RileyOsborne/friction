import './bootstrap';

// Prevent Livewire's blank white error modal during brief container restarts on deploy
function installLivewireDeployGuard() {
    if (window.__frictionLivewireHooked) return;
    if (!window.Livewire || typeof window.Livewire.hook !== 'function') return;

    window.__frictionLivewireHooked = true;

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, content, preventDefault }) => {
            if (status === 419) {
                preventDefault();
                window.location.reload();
                return;
            }
            if (status === 0 || status === 502 || status === 503 || status === 504 || !content) {
                preventDefault();
            }
        });
    });
}

installLivewireDeployGuard();
document.addEventListener('livewire:init', installLivewireDeployGuard);


