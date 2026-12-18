import './bootstrap';

// Prevent Livewire's blank white error modal during brief container restarts on deploy
document.addEventListener('livewire:init', () => {
    if (!window.Livewire || typeof window.Livewire.hook !== 'function') return;

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419) {
                preventDefault();
                window.location.reload();
                return;
            }
            if (status === 0 || status === 502 || status === 503 || status === 504) {
                preventDefault();
            }
        });
    });
});

