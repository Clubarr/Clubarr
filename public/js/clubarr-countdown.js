{
    const section = document.querySelector('[data-server-time]');
    if (section) {
        const start = performance.now();
        const clock = Number(section.dataset.serverTime);
        const cards = [...section.querySelectorAll('[data-opens]')].map(card => {
            const time = card.querySelector('time');
            time.textContent = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(time.dateTime));
            const units = card.querySelector('.countdown-units');
            units.hidden = false;
            return { opens: Number(card.dataset.opens), numbers: units.querySelectorAll('strong') };
        });
        const update = () => {
            const now = Math.floor(clock + (performance.now() - start) / 1000);
            for (const card of cards) {
                const seconds = Math.max(0, card.opens - now);
                const values = [Math.floor(seconds / 86400), Math.floor(seconds / 3600) % 24, Math.floor(seconds / 60) % 60, seconds % 60];
                card.numbers.forEach((unit, index) => { unit.textContent = String(values[index]).padStart(2, '0'); });
            }
            if (cards.some(card => card.opens <= now)) {
                window.location.reload();
                return;
            }
            window.setTimeout(update, 500);
        };
        update();
    }
}
