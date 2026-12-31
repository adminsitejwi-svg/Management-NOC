// Dashboard: Status pengiriman barang dari Pengiriman Perangkat, per bulan atau semua data. Keterangan kursornya (data-tip) dari dasbor.js.
(() => {
    const { bulan: data, satuan } = JSON.parse(document.getElementById('data-dasbor-tiket').textContent);
    const pilih = document.getElementById('st-bulan');
    const pita = document.getElementById('st-pita');

    const tampil = () => {
        const isi = pilih.value ? [data[pilih.value] ?? {}] : Object.values(data);
        pita.replaceChildren();
        document.querySelectorAll('#st-ket li').forEach((li) => {
            const n = isi.reduce((jumlah, b) => jumlah + (b[li.dataset.status] ?? 0), 0);
            const teks = n.toLocaleString(document.documentElement.lang);
            li.querySelector('strong').textContent = teks;
            if (n) {
                const ruas = document.createElement('i');
                ruas.className = li.dataset.warna;
                ruas.style.flexGrow = n;
                ruas.dataset.tip = `${li.querySelector('span').textContent}: ${teks} ${satuan}`;
                pita.append(ruas);
            }
        });
        pita.classList.toggle('ada', pita.childElementCount > 0);
    };
    pilih.addEventListener('change', tampil);
    tampil();
})();
