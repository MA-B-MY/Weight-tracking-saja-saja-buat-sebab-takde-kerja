document.addEventListener('DOMContentLoaded', () => {
    // 1. Live Header Clock (reusable on all pages)
    const dateEl = document.getElementById('live-date');
    const timeEl = document.getElementById('live-time');

    function updateClock() {
        if (!dateEl || !timeEl) return;
        const now = new Date();
        const dateOptions = { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' };
        const timeOptions = { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true };

        dateEl.textContent = now.toLocaleDateString('en-GB', dateOptions);
        timeEl.textContent = now.toLocaleTimeString('en-US', timeOptions);
    }

    if (dateEl && timeEl) {
        setInterval(updateClock, 1000);
        updateClock();
    }

    // 2. Live Protein Calculator on Setup Screen
    const heightInput = document.getElementById('setup_height');
    const weightInput = document.getElementById('setup_weight');
    const tierRadios  = document.querySelectorAll('input[name="tier"]');
    const previewEl   = document.getElementById('proteinPreview');
    const methodEl    = document.getElementById('calcMethodNote');

    function updateProteinPreview() {
        if (!heightInput || !weightInput || !previewEl) return;

        const h = parseFloat(heightInput.value);
        const w = parseFloat(weightInput.value);
        const selected = document.querySelector('input[name="tier"]:checked');

        if (!h || h <= 0 || !w || w <= 0 || !selected) {
            previewEl.textContent = '-- g / day';
            methodEl.textContent = 'Enter height & weight to calculate';
            return;
        }

        const minMult = parseFloat(selected.dataset.min);
        const maxMult = parseFloat(selected.dataset.max);
        const hM = h / 100.0;
        const bmi = w / (hM * hM);

        let effectiveWeight = w;
        let methodText = `BMI ${bmi.toFixed(1)} • Standard Body Weight`;

        if (bmi > 25.0) {
            const idealW = 22.0 * (hM * hM);
            effectiveWeight = idealW + 0.4 * (w - idealW);
            methodText = `BMI ${bmi.toFixed(1)} • Height-Adjusted Weight (${effectiveWeight.toFixed(1)} kg)`;
        }

        const minG = Math.round(effectiveWeight * minMult);
        const maxG = Math.round(effectiveWeight * maxMult);

        previewEl.textContent = `${minG} – ${maxG} g / day`;
        methodEl.textContent = methodText;
    }

    if (heightInput && weightInput) {
        heightInput.addEventListener('input', updateProteinPreview);
        weightInput.addEventListener('input', updateProteinPreview);
        tierRadios.forEach(r => r.addEventListener('change', updateProteinPreview));
        updateProteinPreview();
    }

    // 3. Show/Hide Weekly Day Dropdown in Setup
    const freqRadios = document.querySelectorAll('.freq-radio');
    freqRadios.forEach(radio => {
        radio.addEventListener('change', function () {
            const targetBox = document.getElementById(this.dataset.target);
            if (!targetBox) return;
            if (this.value === 'weekly' && this.checked) {
                targetBox.classList.remove('hidden');
            } else {
                targetBox.classList.add('hidden');
            }
        });
    });
});