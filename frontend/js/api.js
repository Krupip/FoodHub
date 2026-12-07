/* FoodHub - api.js
   Komunikasi dengan API backend PHP dan pengelolaan sesi pengguna.
   Harus dimuat setelah main.js. */
'use strict';

// Memeriksa format data user dari server; jika bolehTamu = true, user: null diperbolehkan
function validasiPengguna(data, bolehTamu) {
  if (!data || typeof data !== 'object' || Array.isArray(data) || 'error' in data) {
    throw new Error(PESAN_AUTH);
  }
  const u = data.user;
  if (bolehTamu && u === null) return null;

  // Pastikan id angka positif, nama/email terisi, dan role adalah member/admin
  const idValid = u && /^[1-9]\d*$/.test(String(u.id));
  const isiValid = u && String(u.name || '').trim() && String(u.email || '').trim();
  if (!(idValid && isiValid && ['member', 'admin'].includes(u.role))) {
    throw new Error(PESAN_AUTH);
  }
  return u;
}

// Fungsi utama untuk memanggil endpoint PHP di folder backend/api/
async function api(jalur, opsi = {}) {
  const metode = (opsi.method || 'GET').toUpperCase();
  const [berkas, query] = jalur.split('?');
  const aksi = berkas === 'auth.php' ? new URLSearchParams(query || '').get('action') : null;
  const publik = metode === 'POST' && ['login', 'register'].includes(aksi);

  // Jika body berupa FormData (upload foto), biarkan browser mengatur Content-Type sendiri
  const header = { 'Content-Type': 'application/json' };
  let badan = opsi.body;
  if (badan instanceof FormData) {
    delete header['Content-Type'];
  } else if (badan && typeof badan === 'object') {
    // Ubah objek JS menjadi teks JSON sebelum dikirim ke PHP
    badan = JSON.stringify(badan);
  }

  // Kirim request ke backend dengan membawa cookie session (credentials: 'same-origin')
  const respons = await fetch(akar + '../backend/api/' + jalur, {
    ...opsi, method: metode, credentials: 'same-origin', headers: header, body: badan
  });
  const data = await respons.json().catch(() => ({}));
  const cekSesi = (metode === 'GET' && aksi === 'me') || publik;

  // Simpan atau hapus status penggunaAktif di memori berdasarkan hasil autentikasi
  if (respons.ok && cekSesi) {
    penggunaAktif = validasiPengguna(data, aksi === 'me');
  } else if ((respons.ok && aksi === 'logout') || (respons.status === 401 && !publik)) {
    penggunaAktif = null;
  }

  // Jika HTTP status error (4xx/5xx), lempar error agar ditangkap oleh coba() atau pasangForm()
  if (!respons.ok) {
    throw Object.assign(new Error(data?.error || 'Terjadi kesalahan sistem.'), { status: respons.status });
  }
  return data;
}
