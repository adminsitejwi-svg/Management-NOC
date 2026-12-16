use std::time::Duration;

use sqlx::mysql::{MySqlConnectOptions, MySqlPool, MySqlPoolOptions};

use crate::config::Config;
use crate::pemantau::Hasil;

#[derive(Debug, Clone, sqlx::FromRow)]
pub struct Host {
    pub id: u64,
    pub alamat: String,
    pub port: u16,
}

/// Pool dibuat tanpa langsung terhubung, sehingga layanan tetap bisa menyala
/// walaupun MySQL XAMPP belum dijalankan.
pub fn buat_pool(config: &Config) -> MySqlPool {
    let opsi = MySqlConnectOptions::new()
        .host(&config.db_host)
        .port(config.db_port)
        .database(&config.db_nama)
        .username(&config.db_user)
        .password(&config.db_password);

    MySqlPoolOptions::new()
        .max_connections(5)
        .acquire_timeout(Duration::from_secs(5))
        .connect_lazy_with(opsi)
}

pub async fn host_aktif(pool: &MySqlPool) -> sqlx::Result<Vec<Host>> {
    sqlx::query_as("SELECT id, alamat, port FROM hosts WHERE aktif = 1 ORDER BY id")
        .fetch_all(pool)
        .await
}

pub async fn cari_host(pool: &MySqlPool, id: u64) -> sqlx::Result<Option<Host>> {
    sqlx::query_as("SELECT id, alamat, port FROM hosts WHERE id = ?")
        .bind(id)
        .fetch_optional(pool)
        .await
}

/// Menyimpan status terbaru dan riwayatnya dalam satu transaksi. Hasil dibuang
/// bila host dihapus atau alamatnya diubah saat pengecekan masih berjalan.
pub async fn simpan_hasil(pool: &MySqlPool, host: &Host, hasil: &Hasil) -> sqlx::Result<bool> {
    let status = if hasil.online { "online" } else { "offline" };
    let mut tx = pool.begin().await?;

    // status_sejak harus diisi sebelum status: MySQL memproses SET dari kiri ke kanan.
    let cocok = sqlx::query(
        "UPDATE hosts
         SET status_sejak = IF(status = ?, status_sejak, UTC_TIMESTAMP()),
             status = ?, latensi_ms = ?, pesan = ?, dicek_pada = UTC_TIMESTAMP()
         WHERE id = ? AND alamat = ? AND port = ?",
    )
    .bind(status)
    .bind(status)
    .bind(hasil.latensi_ms)
    .bind(&hasil.pesan)
    .bind(host.id)
    .bind(&host.alamat)
    .bind(host.port)
    .execute(&mut *tx)
    .await?
    .rows_affected();

    if cocok == 0 {
        tx.rollback().await?;
        return Ok(false);
    }

    sqlx::query(
        "INSERT INTO pengecekan (host_id, online, latensi_ms, pesan, dicek_pada)
         VALUES (?, ?, ?, ?, UTC_TIMESTAMP())",
    )
    .bind(host.id)
    .bind(hasil.online)
    .bind(hasil.latensi_ms)
    .bind(&hasil.pesan)
    .execute(&mut *tx)
    .await?;

    tx.commit().await?;
    Ok(true)
}

pub async fn hapus_riwayat_lama(pool: &MySqlPool, hari: u32) -> sqlx::Result<()> {
    sqlx::query("DELETE FROM pengecekan WHERE dicek_pada < UTC_TIMESTAMP() - INTERVAL ? DAY")
        .bind(hari)
        .execute(pool)
        .await?;
    Ok(())
}
