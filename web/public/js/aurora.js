// Latar aurora bergerak untuk halaman login, daftar, dan lupa kata sandi.
// Satu kanvas mengisi seluruh layar; sisi kanan kartu tembus pandang, jadi auroranya menyambung.
// Tanpa WebGL, halaman tetap memakai gambar diam img/gelombang.svg dari auth.css.
(() => {
    const KECEPATAN = 0.8;

    const FRAGMENT = `
        precision highp float;
        uniform vec2 ukuran;
        uniform float waktu;

        float acak(vec2 p) {
            p = fract(p * vec2(123.34, 345.45));
            p += dot(p, p + 34.345);
            return fract(p.x * p.y);
        }

        float derau(vec2 p) {
            vec2 i = floor(p);
            vec2 f = fract(p);
            f = f * f * (3.0 - 2.0 * f);
            return mix(mix(acak(i), acak(i + vec2(1.0, 0.0)), f.x),
                       mix(acak(i + vec2(0.0, 1.0)), acak(i + vec2(1.0, 1.0)), f.x), f.y);
        }

        // Satu tirai aurora: tepi bawah terang, lalu memudar ke atas dengan berkas-berkas tegak.
        float tirai(vec2 p, float dasar, float benih, float panjang) {
            float y = dasar
                + 0.110 * sin(p.x * 1.9 + waktu * 0.55 + benih)
                + 0.055 * sin(p.x * 4.3 - waktu * 0.42 + benih * 2.3)
                + 0.100 * (derau(vec2(p.x * 1.6 + benih, waktu * 0.25)) - 0.5);
            float d = p.y - y;
            float ekor = panjang * (0.55 + 0.9 * derau(vec2(p.x * 2.6 - benih, waktu * 0.35)));
            float badan = smoothstep(-0.075, 0.035, d) * exp(-max(d, 0.0) / ekor);

            float lipatan = p.x + 0.12 * sin(p.y * 3.0 + waktu * 0.4 + benih);
            float berkas = 0.68 + 0.42 * derau(vec2(lipatan * 15.0 + benih, waktu * 0.7));
            float terang = 0.60 + 0.40 * smoothstep(0.15, 0.75, derau(vec2(p.x * 1.2 - waktu * 0.22, benih)));
            return badan * berkas * terang;
        }

        // Menumpuk cahaya (screen), supaya warna yang bertemu makin terang, bukan kusam.
        vec3 cahaya(vec3 bawah, vec3 atas) {
            return 1.0 - (1.0 - bawah) * (1.0 - atas);
        }

        void main() {
            vec2 p = gl_FragCoord.xy / ukuran.y;
            float rasio = ukuran.x / ukuran.y;

            // Di layar tegak (HP) aurora dinaikkan supaya terlihat di atas formulir.
            float dasar = mix(0.80, 0.56, smoothstep(0.6, 1.2, rasio));

            vec3 navy = vec3(0.085, 0.140, 0.365);
            vec3 biru = vec3(0.130, 0.360, 0.760);
            vec3 muda = vec3(0.330, 0.690, 0.920);
            vec3 krem = vec3(0.990, 0.930, 0.820);

            vec3 warna = mix(navy, vec3(0.120, 0.225, 0.500), p.y);
            warna = cahaya(warna, biru * 0.95 * tirai(p, dasar + 0.14, 4.7, 0.34));
            warna = cahaya(warna, muda * 0.75 * tirai(p, dasar + 0.06, 1.3, 0.20));
            warna = cahaya(warna, krem * tirai(p, dasar, 0.2, 0.085));

            // Bagian bawah tetap gelap supaya tulisan putih terbaca.
            warna = mix(navy, warna, smoothstep(dasar - 0.24, dasar - 0.06, p.y));

            // Bintik halus supaya gradasi tidak bergaris-garis.
            gl_FragColor = vec4(warna + (acak(gl_FragCoord.xy) - 0.5) / 160.0, 1.0);
        }`;

    const kanvas = document.getElementById('aurora');
    const gl = kanvas?.getContext('webgl', { antialias: false, powerPreference: 'low-power' });
    if (!gl) {
        return;
    }

    const program = gl.createProgram();
    const pasang = (jenis, sumber) => {
        const shader = gl.createShader(jenis);
        gl.shaderSource(shader, sumber);
        gl.compileShader(shader);
        gl.attachShader(program, shader);
    };
    pasang(gl.VERTEX_SHADER, 'attribute vec2 titik; void main() { gl_Position = vec4(titik, 0.0, 1.0); }');
    pasang(gl.FRAGMENT_SHADER, FRAGMENT);
    gl.linkProgram(program);
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
        return;
    }
    gl.useProgram(program);

    // Satu segitiga besar yang menutup seluruh layar.
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    const titik = gl.getAttribLocation(program, 'titik');
    gl.enableVertexAttribArray(titik);
    gl.vertexAttribPointer(titik, 2, gl.FLOAT, false, 0, 0);

    const uUkuran = gl.getUniformLocation(program, 'ukuran');
    const uWaktu = gl.getUniformLocation(program, 'waktu');

    // Waktu diambil dari jam, jadi aurora tidak melompat saat pindah halaman login ke daftar.
    const gambar = () => {
        // Gambarnya serba halus, jadi cukup 3/4 resolusi supaya ringan.
        const lebar = Math.round(innerWidth * 0.75);
        const tinggi = Math.round(innerHeight * 0.75);
        if (kanvas.width !== lebar || kanvas.height !== tinggi) {
            kanvas.width = lebar;
            kanvas.height = tinggi;
            gl.viewport(0, 0, lebar, tinggi);
        }
        gl.uniform2f(uUkuran, lebar, tinggi);
        gl.uniform1f(uWaktu, ((Date.now() / 1000) % 3600) * KECEPATAN);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
    };

    // Hormati pengaturan "kurangi animasi" di perangkat pengguna.
    const diam = matchMedia('(prefers-reduced-motion: reduce)');
    const putar = () => {
        gambar();
        if (!diam.matches) {
            requestAnimationFrame(putar);
        }
    };
    diam.addEventListener('change', () => !diam.matches && putar());
    addEventListener('resize', () => diam.matches && gambar());

    putar();
    kanvas.hidden = false;
})();
