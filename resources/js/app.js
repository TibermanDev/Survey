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

// Daftar karyawan bercentang (ekspor PDF / pindah folder): centang semua, hitung yang dipilih, aktifkan tombol.
document.querySelectorAll('[data-export-form]').forEach((form) => {
    const all = form.querySelector('[data-export-all]');
    const items = [...form.querySelectorAll('[data-export-item]')];
    const buttons = [...form.querySelectorAll('[data-export-button]')];
    const counts = [...form.querySelectorAll('[data-export-count]')];
    const update = () => {
        const n = items.filter((i) => i.checked).length;
        counts.forEach((c) => { c.textContent = n; });
        buttons.forEach((b) => { b.disabled = n === 0; });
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

// Konfirmasi sebelum kirim: <form data-confirm="Yakin?">
document.addEventListener('submit', (e) => {
    const msg = e.target.dataset?.confirm;
    if (msg && !window.confirm(msg)) e.preventDefault();
});

// Folder: seret baris karyawan (atau semua yang dicentang) lalu lepas di folder tujuan.
const dropForm = document.querySelector('[data-drop-form]');
if (dropForm) {
    let dragging = [];
    const highlight = ['border-teal-500', 'bg-teal-50', 'scale-[1.02]'];

    document.querySelectorAll('[data-drag-row]').forEach((row) => {
        row.addEventListener('dragstart', (e) => {
            const own = row.querySelector('[data-export-item]');
            const checked = [...document.querySelectorAll('[data-export-item]:checked')].map((i) => i.value);
            dragging = own?.checked ? checked : [row.dataset.dragRow];

            const label = dragging.length > 1 ? `${dragging.length} karyawan` : row.dataset.dragName;
            const ghost = document.createElement('div');
            ghost.textContent = `📁 Pindahkan ${label}`;
            ghost.className = 'fixed -top-20 left-0 rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white shadow-lg';
            document.body.appendChild(ghost);
            e.dataTransfer.setDragImage(ghost, 16, 16);
            setTimeout(() => ghost.remove());
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', dragging.join(','));
            document.body.classList.add('is-dragging');
        });
        row.addEventListener('dragend', () => {
            dragging = [];
            document.body.classList.remove('is-dragging');
        });
    });

    document.querySelectorAll('[data-drop-folder]').forEach((folder) => {
        folder.addEventListener('dragover', (e) => {
            if (!dragging.length) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            folder.classList.add(...highlight);
        });
        folder.addEventListener('dragleave', () => folder.classList.remove(...highlight));
        folder.addEventListener('drop', (e) => {
            e.preventDefault();
            folder.classList.remove(...highlight);
            if (!dragging.length) return;
            dropForm.folder_id.value = folder.dataset.dropFolder;
            dragging.forEach((code) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'codes[]';
                input.value = code;
                dropForm.appendChild(input);
            });
            dropForm.submit();
        });
    });
}
