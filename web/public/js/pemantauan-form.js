// Form tambah / ubah device: pilihan PT → Judul → Sub Judul, "Other", community, dan tes koneksi SNMP.
(() => {
    const { id, data, kata, aman, ambil, pilihJudul } = Pantau;
    const form = id('form-device');

    // ===== PT → Judul → Sub Judul =====
    const tempat = id('tempat');
    const isi = pilihJudul(tempat, form.elements.judul_id);
    const gantiPt = (terpilih) => {
        const pt = id('pilih-pt').value;
        const daftar = data.pohon[pt] ?? [];
        isi(daftar, terpilih, { judul: kata(!pt ? 'Pilih PT dulu' : daftar.length ? 'Pilih Judul' : 'Belum ada judul di PT ini') });
        tempat.querySelector('[data-judul]').disabled = !daftar.length;
    };
    id('pilih-pt').addEventListener('change', () => gantiPt(0));
    gantiPt(Number(tempat.dataset.terpilih));

    // ===== Vendor & Device Group: "Other" diisi sendiri =====
    form.querySelectorAll('[data-lain]').forEach((input) => {
        const pilihan = form.elements[input.dataset.lain];
        pilihan.addEventListener('change', () => {
            const lain = pilihan.value === 'Other';
            input.hidden = !lain;
            input.required = lain;
            if (lain) {
                input.focus();
            }
        });
    });

    // ===== Community =====
    const pilih = id('pilih-community');
    const tampilkan = () => {
        const manual = pilih.value === 'manual';
        id('kotak-community').hidden = !manual;
        if (!manual) {
            form.elements.snmp_community.value = '';
        }
    };
    pilih.addEventListener('change', tampilkan);

    // ===== Tes koneksi: tidak menyimpan apa pun =====
    id('tes-snmp').addEventListener('click', async (event) => {
        const { ip_address: ip, snmp_port: port } = form.elements;
        if (![ip, port].every((x) => x.reportValidity())) {
            return;
        }
        const hasil = id('hasil-tes');
        event.currentTarget.disabled = true;
        hasil.className = '';
        hasil.textContent = kata('Menghubungi perangkat...');
        const kirim = new FormData();
        Object.entries({ id: data.form.id ?? '', ip_address: ip.value.trim(), snmp_port: port.value, snmp_community_pilih: pilih.value, snmp_community: form.elements.snmp_community.value }).forEach(([k, v]) => kirim.append(k, v));
        try {
            const r = await ambil(data.form.tes, { method: 'POST', body: kirim });
            hasil.className = r.ok ? 'baik' : 'gagal';
            hasil.innerHTML = `<strong>${aman(r.pesan)}</strong>${r.info ? `<dl>${Object.entries(r.info).map(([k, v]) => `<div><dt>${k}</dt><dd>${aman(v)}</dd></div>`).join('')}</dl>` : ''}`;
            if (r.pilih) {
                pilih.value = r.pilih;
            }
        } catch (galat) {
            hasil.className = 'gagal';
            hasil.textContent = galat.isi?.message ?? kata('Permintaan gagal, coba lagi.');
        }
        id('tes-snmp').disabled = false;
    });
})();
