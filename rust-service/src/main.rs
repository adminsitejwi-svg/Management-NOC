//! Layanan pemantau host: mengecek port TCP secara paralel, menyimpan hasilnya
//! ke MySQL, dan menyediakan API kecil yang dipanggil Laravel.

mod api;
mod config;
mod db;
mod pemantau;

use std::sync::Arc;
use std::time::Duration;

use anyhow::Context;
use tokio::net::TcpListener;
use tokio::time::MissedTickBehavior;
use tracing::{error, info};

use crate::config::Config;
use crate::pemantau::Pemantau;

#[tokio::main]
async fn main() -> anyhow::Result<()> {
    tracing_subscriber::fmt().with_target(false).init();

    let config = Config::muat()?;
    let pool = db::buat_pool(&config);
    let pemantau = Arc::new(Pemantau::baru(pool, config.batas_waktu));

    let alamat = ("127.0.0.1", config.port);
    let listener = TcpListener::bind(alamat).await.with_context(|| {
        format!("port {} sudah dipakai. Mungkin layanan ini sudah berjalan", config.port)
    })?;
    info!("API siap di http://127.0.0.1:{}", config.port);

    tokio::spawn(jalankan_berkala(pemantau.clone(), config.interval, config.simpan_hari));

    let app = api::router(pemantau, config.token);
    axum::serve(listener, app)
        .with_graceful_shutdown(async {
            let _ = tokio::signal::ctrl_c().await;
            info!("berhenti");
        })
        .await?;

    Ok(())
}

/// Mengecek semua host aktif setiap `interval`. Kegagalan database hanya dicatat,
/// supaya layanan pulih sendiri saat MySQL menyala lagi.
async fn jalankan_berkala(pemantau: Arc<Pemantau>, interval: Duration, simpan_hari: u32) {
    let mut jadwal = tokio::time::interval(interval);
    jadwal.set_missed_tick_behavior(MissedTickBehavior::Delay);

    loop {
        jadwal.tick().await;

        match pemantau.cek_semua().await {
            Ok(r) => info!("{} host dicek: {} online, {} offline", r.dicek, r.online, r.offline),
            Err(e) => {
                error!("pengecekan gagal: {e:#}");
                continue;
            }
        }

        if let Err(e) = db::hapus_riwayat_lama(&pemantau.pool, simpan_hari).await {
            error!("gagal menghapus riwayat lama: {e:#}");
        }
    }
}
