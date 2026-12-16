use std::io::ErrorKind;
use std::sync::Arc;
use std::time::{Duration, Instant};

use serde::Serialize;
use sqlx::MySqlPool;
use tokio::net::{TcpStream, lookup_host};
use tokio::sync::Semaphore;
use tokio::task::JoinSet;
use tokio::time::timeout;

use crate::db;

const MAKS_BERSAMAAN: usize = 100;

#[derive(Debug, Clone, Serialize)]
pub struct Hasil {
    pub online: bool,
    pub latensi_ms: Option<f64>,
    pub pesan: Option<String>,
}

#[derive(Debug, Default, Serialize)]
pub struct Ringkasan {
    pub dicek: usize,
    pub online: usize,
    pub offline: usize,
}

pub struct Pemantau {
    pub pool: MySqlPool,
    batas_waktu: Duration,
    slot: Arc<Semaphore>,
}

impl Pemantau {
    pub fn baru(pool: MySqlPool, batas_waktu: Duration) -> Self {
        Self { pool, batas_waktu, slot: Arc::new(Semaphore::new(MAKS_BERSAMAAN)) }
    }

    pub async fn cek_semua(&self) -> anyhow::Result<Ringkasan> {
        let mut tugas = JoinSet::new();

        for host in db::host_aktif(&self.pool).await? {
            let (slot, batas) = (self.slot.clone(), self.batas_waktu);
            tugas.spawn(async move {
                let _izin = slot.acquire_owned().await;
                let hasil = cek_tcp(&host.alamat, host.port, batas).await;
                (host, hasil)
            });
        }

        let mut ringkasan = Ringkasan::default();
        while let Some(selesai) = tugas.join_next().await {
            let (host, hasil) = selesai?;
            if db::simpan_hasil(&self.pool, &host, &hasil).await? {
                ringkasan.dicek += 1;
                if hasil.online {
                    ringkasan.online += 1;
                } else {
                    ringkasan.offline += 1;
                }
            }
        }
        Ok(ringkasan)
    }

    pub async fn cek_satu(&self, id: u64) -> anyhow::Result<Option<Hasil>> {
        let Some(host) = db::cari_host(&self.pool, id).await? else {
            return Ok(None);
        };
        let hasil = cek_tcp(&host.alamat, host.port, self.batas_waktu).await;
        db::simpan_hasil(&self.pool, &host, &hasil).await?;
        Ok(Some(hasil))
    }
}

/// Membuka koneksi TCP ke host. Latensi hanya menghitung waktu koneksi yang
/// berhasil, tidak termasuk pencarian DNS.
pub async fn cek_tcp(alamat: &str, port: u16, batas: Duration) -> Hasil {
    let tujuan = match timeout(batas, lookup_host((alamat, port))).await {
        Ok(Ok(daftar)) => daftar,
        Ok(Err(_)) => return gagal("Nama host tidak ditemukan"),
        Err(_) => return gagal("DNS tidak menjawab"),
    };

    let mut pesan = "Nama host tidak punya alamat IP";
    for ip in tujuan {
        let mulai = Instant::now();
        pesan = match timeout(batas, TcpStream::connect(ip)).await {
            Ok(Ok(_)) => {
                let ms = mulai.elapsed().as_secs_f64() * 1000.0;
                return Hasil {
                    online: true,
                    latensi_ms: Some((ms * 100.0).round() / 100.0),
                    pesan: None,
                };
            }
            Ok(Err(e)) if e.kind() == ErrorKind::ConnectionRefused => "Port tertutup",
            Ok(Err(e)) if e.kind() == ErrorKind::HostUnreachable => "Host tidak terjangkau",
            Ok(Err(e)) if e.kind() == ErrorKind::NetworkUnreachable => "Jaringan tidak terjangkau",
            Ok(Err(_)) => "Koneksi gagal",
            Err(_) => "Tidak ada jawaban",
        };
    }
    gagal(pesan)
}

fn gagal(pesan: &str) -> Hasil {
    Hasil { online: false, latensi_ms: None, pesan: Some(pesan.to_string()) }
}

#[cfg(test)]
mod tests {
    use super::*;
    use tokio::net::TcpListener;

    const BATAS: Duration = Duration::from_secs(5);

    #[tokio::test]
    async fn port_terbuka_dianggap_online() {
        let listener = TcpListener::bind("127.0.0.1:0").await.unwrap();
        let port = listener.local_addr().unwrap().port();

        let hasil = cek_tcp("127.0.0.1", port, BATAS).await;

        assert!(hasil.online);
        assert!(hasil.latensi_ms.is_some());
        assert!(hasil.pesan.is_none());
    }

    #[tokio::test]
    async fn port_tertutup_dianggap_offline() {
        let listener = TcpListener::bind("127.0.0.1:0").await.unwrap();
        let port = listener.local_addr().unwrap().port();
        drop(listener);

        let hasil = cek_tcp("127.0.0.1", port, BATAS).await;

        assert!(!hasil.online);
        assert_eq!(hasil.pesan.as_deref(), Some("Port tertutup"));
    }

    #[tokio::test]
    async fn nama_host_salah_dianggap_offline() {
        let hasil = cek_tcp("tidak-ada.invalid", 80, BATAS).await;

        assert!(!hasil.online);
        assert!(hasil.latensi_ms.is_none());
    }
}
