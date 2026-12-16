use std::env;
use std::path::PathBuf;
use std::str::FromStr;
use std::time::Duration;

use anyhow::{Context, bail};

/// Satu-satunya sumber pengaturan adalah `.env` milik Laravel, jadi koneksi
/// database dan token tidak perlu ditulis dua kali.
///
/// Dicari dari lokasi pemantau.exe ke atas, jadi folder project bebas dipindah.
fn env_laravel() -> anyhow::Result<PathBuf> {
    if let Ok(berkas) = env::var("PEMANTAU_ENV") {
        return Ok(berkas.into());
    }
    let exe = env::current_exe()?;
    exe.ancestors()
        .map(|folder| folder.join("web").join(".env"))
        .find(|berkas| berkas.is_file())
        .context("web/.env tidak ditemukan di folder project")
}

pub struct Config {
    pub db_host: String,
    pub db_port: u16,
    pub db_nama: String,
    pub db_user: String,
    pub db_password: String,
    pub port: u16,
    pub token: String,
    pub interval: Duration,
    pub batas_waktu: Duration,
    pub simpan_hari: u32,
}

impl Config {
    pub fn muat() -> anyhow::Result<Self> {
        let berkas = env_laravel()?;
        dotenvy::from_path(&berkas)
            .with_context(|| format!("tidak bisa membaca {}", berkas.display()))?;

        let token = teks("PEMANTAU_TOKEN", "");
        if token.len() < 16 {
            bail!("PEMANTAU_TOKEN di .env kosong atau kurang dari 16 karakter");
        }

        Ok(Self {
            db_host: teks("DB_HOST", "127.0.0.1"),
            db_port: angka("DB_PORT", 3306)?,
            db_nama: teks("DB_DATABASE", "management_noc"),
            db_user: teks("DB_USERNAME", "root"),
            db_password: teks("DB_PASSWORD", ""),
            port: angka("PEMANTAU_PORT", 9100)?,
            token,
            interval: Duration::from_secs(angka::<u64>("PEMANTAU_INTERVAL_DETIK", 30)?.max(5)),
            batas_waktu: Duration::from_millis(angka::<u64>("PEMANTAU_TIMEOUT_MS", 3000)?.max(100)),
            simpan_hari: angka::<u32>("PEMANTAU_SIMPAN_HARI", 7)?.max(1),
        })
    }
}

fn teks(kunci: &str, bawaan: &str) -> String {
    env::var(kunci).unwrap_or_else(|_| bawaan.to_string())
}

fn angka<T: FromStr>(kunci: &str, bawaan: T) -> anyhow::Result<T> {
    match env::var(kunci) {
        Ok(v) if !v.trim().is_empty() => match v.trim().parse() {
            Ok(n) => Ok(n),
            Err(_) => bail!("{kunci} di .env harus berupa angka, sekarang berisi \"{v}\""),
        },
        _ => Ok(bawaan),
    }
}
