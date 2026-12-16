use std::sync::Arc;

use axum::extract::{Path, Request, State};
use axum::http::{StatusCode, header};
use axum::middleware::{self, Next};
use axum::response::{IntoResponse, Response};
use axum::routing::{get, post};
use axum::{Json, Router};
use serde_json::json;
use tracing::error;

use crate::pemantau::Pemantau;

pub fn router(pemantau: Arc<Pemantau>, token: String) -> Router {
    let token: Arc<str> = format!("Bearer {token}").into();

    Router::new()
        .route("/cek", post(cek_semua))
        .route("/cek/{id}", post(cek_satu))
        .route_layer(middleware::from_fn_with_state(token, wajib_token))
        .route("/health", get(health))
        .with_state(pemantau)
}

async fn wajib_token(State(token): State<Arc<str>>, req: Request, next: Next) -> Response {
    let dikirim = req.headers().get(header::AUTHORIZATION).map(|v| v.as_bytes());
    if dikirim == Some(token.as_bytes()) {
        next.run(req).await
    } else {
        (StatusCode::UNAUTHORIZED, Json(json!({ "pesan": "Token salah" }))).into_response()
    }
}

async fn health(State(p): State<Arc<Pemantau>>) -> Response {
    let database = sqlx::query("SELECT 1").execute(&p.pool).await.is_ok();
    let kode = if database { StatusCode::OK } else { StatusCode::SERVICE_UNAVAILABLE };
    (kode, Json(json!({ "layanan": "pemantau", "database": database }))).into_response()
}

async fn cek_semua(State(p): State<Arc<Pemantau>>) -> Result<Response, Galat> {
    Ok(Json(p.cek_semua().await?).into_response())
}

async fn cek_satu(State(p): State<Arc<Pemantau>>, Path(id): Path<u64>) -> Result<Response, Galat> {
    Ok(match p.cek_satu(id).await? {
        Some(hasil) => Json(hasil).into_response(),
        None => {
            (StatusCode::NOT_FOUND, Json(json!({ "pesan": "Host tidak ditemukan" }))).into_response()
        }
    })
}

struct Galat(anyhow::Error);

impl From<anyhow::Error> for Galat {
    fn from(e: anyhow::Error) -> Self {
        Self(e)
    }
}

impl IntoResponse for Galat {
    fn into_response(self) -> Response {
        error!("permintaan gagal: {:#}", self.0);
        let isi = Json(json!({ "pesan": "Kesalahan di layanan Rust, lihat jendela log-nya" }));
        (StatusCode::INTERNAL_SERVER_ERROR, isi).into_response()
    }
}
