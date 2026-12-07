/* FoodHub - main.js
   Inti aplikasi: data halaman, fungsi bantu, dan penjalan halaman.
   Dimuat pertama kali di semua halaman HTML sebelum file JS lainnya. */
'use strict';

// 1. Data halaman dan status yang dipakai bersama semua file JS
// Mengambil atribut data-page, data-root, dan data-access dari tag <body>
const { page: halaman, root: akar = '', access: hakAkses = '' } = document.body.dataset;

// Membaca parameter di URL (contoh: ?id=1 atau ?q=soto)
const parameterUrl = new URLSearchParams(location.search);

// Pesan error standar jika respons login/sesi dari server tidak valid
const PESAN_AUTH = 'Respons autentikasi server tidak valid. Silakan coba lagi.';

// Menyimpan data user yang sedang login (null jika belum login)
let penggunaAktif = null;

// Wadah fungsi per halaman (misal HALAMAN.index, HALAMAN.profil, dll.)
const HALAMAN = {};

// 2. Fungsi bantu umum
// Jalan pintas untuk mengambil 1 elemen HTML (mirip document.querySelector)
const $ = pemilih => document.querySelector(pemilih);

// Jalan pintas untuk mengambil banyak elemen HTML sebagai array
const $$ = pemilih => Array.from(document.querySelectorAll(pemilih));

// Mengecek apakah format teks email valid
const emailValid = email => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);

// Membuat URL endpoint admin dengan parameter ?id=...
const urlAdmin = (berkas, id) => 'admin/' + berkas + '.php?id=' + encodeURIComponent(id);

// Mengamankan teks agar karakter HTML (<, >, &, dll.) tidak terbaca sebagai tag HTML
function esc(teks) {
  const pengganti = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };
  return String(teks ?? '').replace(/[&<>"']/g, huruf => pengganti[huruf]);
}

// Menyiapkan alamat gambar yang aman (menambahkan awalan root jika path lokal)
function gambar(path) {
  if (!path) return '';
  if (/^(https?:|data:)/.test(path)) return path;
  return akar + esc(path);
}

// Membuat tampilan kotak pesan saat daftar resep kosong
function kosong(teks) {
  return `<div class="panel empty"><p class="teks-redup">${teks}</p></div>`;
}

// Menampilkan pesan sukses (hijau) atau error (merah) di dalam kotak status form
function tampilkanStatus(elemen, teks, sukses) {
  elemen.className = sukses ? 'ok' : 'err';
  elemen.textContent = teks;
  elemen.hidden = false;
}

// Menampilkan notifikasi kecil (toast) di pojok kanan bawah selama 2,6 detik
function tampilkanToast(teks) {
  let toast = $('#toast');
  if (!toast) {
    toast = document.createElement('div');
    toast.id = 'toast';
    document.body.appendChild(toast);
  }
  toast.textContent = teks;
  toast.className = 'show';
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => { toast.className = ''; }, 2600);
}

// Menjalankan tugas async; jika gagal, pesan error otomatis tampil sebagai toast
async function coba(tugas, pesan) {
  try {
    await tugas();
  } catch (error) {
    tampilkanToast(error.message || pesan);
  }
}

// Membuat HTML kartu resep (dipakai di beranda, daftar resep, dan profil favorit)
function kartuResep(resep) {
  const foto = gambar(resep.image_path);
  const tag = foto ? `<img src="${foto}" alt="${esc(resep.title)}">` : '';
  return `
    <a class="card" href="${akar}detail-resep.html?id=${resep.id}">
      <div class="thumb">${tag}</div>
      <div>
        <h3>${esc(resep.title)}</h3>
        <div class="meta">
          <span>${resep.cook_time_minutes || 30} mnt</span>
          <span>${esc(resep.difficulty || 'sedang')}</span>
        </div>
      </div>
    </a>`;
}

// Mengikat event submit pada form: mencegah klik ganda dan menampilkan error bila gagal
function pasangForm(form, kotak, tugas) {
  let sibuk = false;
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (sibuk) return;
    sibuk = true;
    try {
      const galat = await tugas();
      if (galat) tampilkanStatus(kotak, galat);
    } catch (error) {
      tampilkanStatus(kotak, error.message || 'Terjadi kesalahan.');
    }
    sibuk = false;
  });
}

// 3. Menjalankan navigasi & logika halaman yang sesuai atribut data-page di <body>
async function mulai() {
  const boleh = await mulaiNavigasi();
  if (!boleh || !HALAMAN[halaman]) return;
  try {
    await HALAMAN[halaman]();
  } catch (error) {
    console.error(error);
  }
}

// Jalankan fungsi mulai() setelah seluruh HTML selesai dimuat browser
document.addEventListener('DOMContentLoaded', mulai);
