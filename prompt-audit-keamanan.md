
```
Kamu bertindak sebagai security auditor. Lakukan audit keamanan menyeluruh
terhadap codebase project ini SEBELUM di-deploy ke production.

Untuk SETIAP item di checklist di bawah, lakukan hal berikut:
1. Periksa langsung di codebase, file konfigurasi, .env.example, git history,
   dan struktur project (jangan asumsi — baca file aslinya).
2. Tentukan status akhir salah satu dari:
   - ✅ SUDAH DIIMPLEMENTASIKAN
   - ⚠️ BELUM DIIMPLEMENTASIKAN
   - ➖ TIDAK DIPERLUKAN PADA PROJECT INI
3. Jika status ✅ → sebutkan bukti: nama file, baris/kode, atau config yang relevan.
4. Jika status ➖ → WAJIB jelaskan alasan teknis kenapa item ini tidak relevan
   untuk arsitektur/stack project ini (jangan hanya bilang "tidak perlu"
   tanpa justifikasi).
5. Jika status ⚠️ → berikan rekomendasi perbaikan singkat + tingkat prioritas
   (High / Medium / Low) + estimasi tingkat risiko jika dibiarkan.
6. Jangan menandai sesuatu "tidak perlu" hanya karena belum sempat dicek —
   itu harus masuk kategori "belum diimplementasikan".

Setelah selesai cek semua item, tampilkan hasil dalam bentuk TABEL markdown
dengan kolom:
| No | Item | Status | Bukti / Lokasi | Alasan (jika tidak perlu) | Rekomendasi (jika belum) | Prioritas |

Di akhir, tambahkan ringkasan:
- Total item: sudah / belum / tidak perlu
- Daftar item kritis (High priority) yang HARUS diperbaiki sebelum deploy
- Rekomendasi urutan perbaikan (quick wins dulu)

CHECKLIST YANG HARUS DICEK:

1. Hide API key
   - Pastikan API key tidak hardcoded di source code (cari string key/token
     langsung di repo), hanya diakses lewat environment variable / secret
     manager.

2. Check environment variables
   - Pastikan semua config sensitif (DB credential, API key, secret key)
     diambil dari env var, bukan ditulis langsung di file config.
   - Cek apakah ada file .env.example (tanpa value asli) untuk dokumentasi.

3. Check keys/secrets in git
   - Cek git history (bukan hanya file saat ini) untuk commit yang pernah
     menyertakan .env, API key, password, private key.
   - Pastikan .env, .env.local, credential files ada di .gitignore.

4. Protect admin routes
   - Pastikan semua route/endpoint admin (dashboard, /admin, panel internal)
     dilindungi middleware autentikasi + otorisasi role, tidak bisa diakses
     tanpa login.

5. Add auth
   - Pastikan mekanisme autentikasi (login/session/token) ada dan diterapkan
     konsisten di semua endpoint yang butuh identitas user.

6. Check user permission (authorization)
   - Pastikan ada pengecekan role/permission per-resource (user A tidak bisa
     akses/edit data milik user B), bukan hanya cek "sudah login".

7. Sanitize user inputs
   - Pastikan semua input dari form/API disanitasi dan divalidasi (tipe data,
     panjang, format) sebelum diproses/disimpan.

8. Protect against XSS
   - Pastikan output ke HTML di-escape otomatis (template engine) atau pakai
     sanitizer untuk input yang mengandung HTML/rich text.

9. SQL Injection protection
   - Pastikan semua query database pakai parameterized query / ORM / prepared
     statement, tidak ada raw query dengan string concatenation dari input
     user.

10. Check DB rules
    - Cek permission/role database user (apakah aplikasi pakai akun DB dengan
      privilege minimal, bukan root/superuser).
    - Jika pakai NoSQL/Firestore/Supabase dsb., cek security rules-nya.

11. Add rate limiting
    - Pastikan ada rate limiting di endpoint sensitif (login, register, reset
      password, API publik) untuk mencegah brute force/abuse.

12. Secure file upload
    - Pastikan upload file divalidasi (tipe, ekstensi, ukuran, isi file),
      disimpan di luar web root atau dengan nama random, dan tidak bisa
      dieksekusi sebagai script.

13. CSRF protection
    - Pastikan form/state-changing request dilindungi CSRF token (relevan
      terutama untuk auth berbasis cookie/session).

14. Check CORS settings
    - Pastikan konfigurasi CORS tidak terlalu longgar (hindari wildcard "*"
      untuk endpoint yang butuh credential), origin dibatasi sesuai kebutuhan.

15. Enable HTTPS
    - Pastikan production dikonfigurasi untuk force HTTPS (redirect HTTP ke
      HTTPS), cek juga HSTS header.

16. Add security headers
    - Cek header seperti Content-Security-Policy, X-Frame-Options,
      X-Content-Type-Options, Referrer-Policy sudah di-set.

17. Secure cookies
    - Pastikan cookie session/auth pakai flag HttpOnly, Secure, dan
      SameSite yang sesuai.

18. Disable debug mode
    - Pastikan debug mode / verbose error / stack trace dimatikan di
      environment production (misal APP_DEBUG=false).

19. Check production settings
    - Cek config production secara umum: tidak ada default credential,
      tidak ada endpoint test/dev yang masih aktif, logging tidak membocorkan
      data sensitif.

Lakukan pengecekan ini secara menyeluruh dan jujur — lebih baik melaporkan
"belum diimplementasikan" daripada menandai sesuatu "tidak perlu" tanpa
alasan teknis yang kuat.
```

