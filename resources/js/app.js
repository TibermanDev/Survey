// Pertanyaan "pilih maksimal N": nonaktifkan pilihan lain setelah N dicentang.
document.querySelectorAll('[data-max]').forEach((group) => {
    const max = Number(group.dataset.max);
    const boxes = [...group.querySelectorAll('input[type=checkbox]')];
    const update = () => {
        const full = boxes.filter((b) => b.checked).length >= max;
        boxes.forEach((b) => {
            b.disabled = full && !b.checked;
            b.closest('label')?.classList.toggle('opacity-40', b.disabled);
        });
    };
    boxes.forEach((b) => b.addEventListener('change', update));
    update();
});

// Saat dicetak, buka bagian yang dilipat tapi tetap perlu ikut tercetak.
window.addEventListener('beforeprint', () => {
    document.querySelectorAll('details[data-print-open]').forEach((d) => (d.open = true));
});

// Pilihan "Lainnya": tampilkan kolom isian saat dipilih.
document.querySelectorAll('[data-other]').forEach((box) => {
    const fieldset = box.closest('fieldset');
    const other = fieldset.querySelector('input[value="Lainnya"]');
    const input = box.querySelector('input');
    const update = (focus) => {
        box.classList.toggle('hidden', !other.checked);
        if (other.checked && focus) input.focus();
    };
    fieldset.querySelectorAll('input[type=checkbox], input[type=radio]').forEach((el) =>
        el.addEventListener('change', () => update(el === other)),
    );
    update(false);
});

// Ekspor PDF per karyawan: centang semua, hitung yang dipilih, aktifkan tombol.
document.querySelectorAll('[data-export-form]').forEach((form) => {
    const all = form.querySelector('[data-export-all]');
    const items = [...form.querySelectorAll('[data-export-item]')];
    const button = form.querySelector('[data-export-button]');
    const count = form.querySelector('[data-export-count]');
    const update = () => {
        const n = items.filter((i) => i.checked).length;
        count.textContent = n;
        button.disabled = n === 0;
        if (all) {
            all.checked = n > 0 && n === items.length;
            all.indeterminate = n > 0 && n < items.length;
        }
    };
    all?.addEventListener('change', () => { items.forEach((i) => { i.checked = all.checked; }); update(); });
    items.forEach((i) => i.addEventListener('change', update));
    update();
});

// Tombol "Salin teks": <button data-copy="#id-textarea">
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    const field = document.querySelector(btn.dataset.copy);
    if (!field) return;
    const label = btn.textContent;
    try {
        await navigator.clipboard.writeText(field.value);
    } catch {
        field.select();
        document.execCommand('copy'); // cadangan untuk browser lama / HTTP
    }
    btn.textContent = 'Tersalin ✓';
    setTimeout(() => { btn.textContent = label; }, 2000);
});
