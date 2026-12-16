// Halaman Export PDF laporan history: grafik digambar ulang selebar kertas saat dicetak (body.cetak = lebar isi A4 landscape).
LaporanSensor.isi(JSON.parse(document.getElementById('data-laporan').textContent));
const siapCetak = (ya) => {
    document.body.classList.toggle('cetak', ya);
    LaporanSensor.gambar();
};
addEventListener('beforeprint', () => siapCetak(true));
addEventListener('afterprint', () => siapCetak(false));
document.getElementById('cetak').addEventListener('click', () => print());
