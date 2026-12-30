<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FcgidTimeoutController;
use App\Http\Controllers\SinkronisasiController;
use App\Http\Controllers\PtkController;
use App\Http\Controllers\RombelController;
use App\Http\Controllers\PdController;
use App\Http\Controllers\ReferensiController;
use App\Http\Controllers\PenilaianController;
use App\Http\Controllers\UkkController;
use App\Http\Controllers\ProjekController;
use App\Http\Controllers\WalasController;
use App\Http\Controllers\PklController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\SignedUrlController;
use App\Http\Controllers\TtdGuruController;

Route::group(['prefix' => 'auth'], function () {
    Route::get('semester', [AuthController::class, 'semester']);
    Route::get('/allow-register', [AuthController::class, 'allow_register']);
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('google/exchange', [SocialAuthController::class, 'exchange'])->middleware('throttle:10,1');
    Route::post('google/accounts', [SocialAuthController::class, 'accounts'])->middleware('throttle:10,1');
    Route::post('google/select', [SocialAuthController::class, 'selectAccount'])->middleware('throttle:10,1');
    Route::post('reset-password', [AuthController::class, 'reset_password'])->middleware('throttle:5,1');
    Route::post('get-email', [AuthController::class, 'get_email'])->middleware('throttle:5,1'); 
    Route::group(['middleware' => 'auth:sanctum'], function() {
        Route::get('logout', [AuthController::class, 'logout']);
        Route::get('user', [AuthController::class, 'user']);
        Route::post('user', [AuthController::class, 'user']);
        Route::post('google/link-token', [SocialAuthController::class, 'createLinkToken']);
        Route::delete('google/unlink', [SocialAuthController::class, 'unlink']);
    });
});
Route::group(['prefix' => 'sinkronisasi'], function () {
    Route::post('/synchronizer', [SinkronisasiController::class, 'synchronizer'])->middleware(['auth.apikey', 'throttle:120,1']);
    Route::post('/register', [SinkronisasiController::class, 'register'])->middleware('throttle:30,1');
});
Route::group(['middleware' => 'auth:sanctum'], function () {
    Route::post('/signed-url', [SignedUrlController::class, 'create']);
    Route::group(['prefix' => 'dashboard'], function () {
        Route::get('/', [DashboardController::class, 'index']);
        Route::post('/', [DashboardController::class, 'index']);
        Route::post('/wali', [DashboardController::class, 'wali']);
        Route::post('/wali-matpil', [DashboardController::class, 'wali_matpil']);
        Route::post('/status-penilaian', [DashboardController::class, 'status_penilaian']);
        Route::post('/detil-penilaian', [DashboardController::class, 'detil_penilaian']);
        Route::post('/generate-nilai', [DashboardController::class, 'generate_nilai']);
        Route::post('/generate-nilai-pkl-bulk', [DashboardController::class, 'generate_nilai_pkl_bulk']);
        Route::post('/generate-nilai-sub-mapel-bulk', [DashboardController::class, 'generate_nilai_sub_mapel_bulk']);
    });
    Route::group(['prefix' => 'sinkronisasi'], function () {
        Route::get('/', [SinkronisasiController::class, 'index']);
        Route::post('/dapodik', [SinkronisasiController::class, 'proses_sync']);
        Route::get('/hitung/{sekolah_id}', [SinkronisasiController::class, 'hitung']);
        Route::get('/rombongan-belajar', [SinkronisasiController::class, 'rombongan_belajar']);
        Route::post('/matev-rapor', [SinkronisasiController::class, 'matev_rapor']);
        Route::post('/kirim-nilai', [SinkronisasiController::class, 'kirim_nilai']);
        Route::get('/get-matev-rapor', [SinkronisasiController::class, 'get_matev_rapor']);
        Route::get('/erapor', [SinkronisasiController::class, 'erapor']);
        Route::post('/kirim-data', [SinkronisasiController::class, 'kirim_data']);
        Route::get('/nilai-dapodik', [SinkronisasiController::class, 'nilai_dapodik']);
        Route::post('/cek-koneksi', [SinkronisasiController::class, 'cek_koneksi']);
        Route::get('/fcgid-timeout', [FcgidTimeoutController::class, 'status']);
        Route::post('/fcgid-timeout', [FcgidTimeoutController::class, 'update']);
    });
    Route::group(['prefix' => 'setting'], function () {
        Route::get('/', [SettingController::class, 'index']);
        Route::post('/update', [SettingController::class, 'update']);
        Route::get('users', [SettingController::class, 'users']);
        Route::post('detil-user', [SettingController::class, 'detil_user']);
        Route::post('update-user', [SettingController::class, 'update_user']);
        Route::post('update-akses', [SettingController::class, 'update_akses']);
        Route::post('generate-pengguna', [SettingController::class, 'generate_pengguna']);
        Route::post('login-sebagai', [SettingController::class, 'login_sebagai']);
        Route::get('unduh-pengguna', [SettingController::class, 'unduh_pengguna']);
        Route::post('foto-cover', [SettingController::class, 'foto_cover']);
        Route::post('reset-setting', [SettingController::class, 'reset_setting']);
        Route::get('/unduhan', [SettingController::class, 'unduhan']);
        Route::get('/changelog', [SettingController::class, 'changelog']);
        Route::get('/github', [SettingController::class, 'github']);
        Route::get('/check-update', [SettingController::class, 'check_update']);
        Route::post('/proses-update', [SettingController::class, 'proses_update']);
        Route::post('/proses-backup', [SettingController::class, 'proses_backup']);
        Route::post('/backup-schedule', [SettingController::class, 'backup_schedule']);
        Route::post('/inspect-backup', [SettingController::class, 'inspect_backup']);
        Route::post('/proses-restore', [SettingController::class, 'proses_restore']);
        Route::get('/unduh-backup/{file}', [SettingController::class, 'unduh_backup']);
        Route::post('/upload-restore', [SettingController::class, 'upload_restore']);
        Route::post('/hapus-file', [SettingController::class, 'hapus_file']);
        Route::post('/status-penilaian', [SettingController::class, 'status_penilaian']);
        Route::get('/sync-token/status', [SettingController::class, 'sync_token_status']);
        Route::post('/sync-token/generate', [SettingController::class, 'generate_sync_token']);
        Route::post('/sync-token/clear', [SettingController::class, 'clear_sync_token']);
    });
    Route::group(['prefix' => 'referensi'], function () {
        Route::group(['prefix' => 'ptk'], function () {
            Route::get('/', [PtkController::class, 'index']);
            Route::post('/detil', [PtkController::class, 'show']);
            Route::post('/update', [PtkController::class, 'update']);
            Route::post('/upload', [PtkController::class, 'upload']);
            Route::post('/simpan', [PtkController::class, 'simpan']);
            Route::post('/hapus', [PtkController::class, 'hapus']);
        });
        Route::group(['prefix' => 'rombongan-belajar'], function () {
            Route::get('/', [RombelController::class, 'index']);
            Route::post('/pembelajaran', [RombelController::class, 'pembelajaran']);
            Route::post('/simpan-pembelajaran', [RombelController::class, 'simpan_pembelajaran']);
            Route::post('/hapus-pembelajaran', [RombelController::class, 'hapus_pembelajaran']);
            Route::post('/anggota-rombel', [RombelController::class, 'anggota_rombel']);
            Route::post('/hapus-anggota-rombel', [RombelController::class, 'hapus_anggota_rombel']);
            Route::post('/hapus', [RombelController::class, 'hapus']);
        });
        Route::group(['prefix' => 'pd'], function () {
            Route::get('/', [PdController::class, 'index']);
            Route::get('/detil/{id}', [PdController::class, 'show']);
            Route::post('/update', [PdController::class, 'update']);
            Route::get('/foto-info', [PdController::class, 'foto_info']);
            Route::post('/foto-setelan', [PdController::class, 'foto_setelan']);
            Route::post('/upload-foto', [PdController::class, 'upload_foto']);
        });
        Route::get('/mata-pelajaran', [ReferensiController::class, 'index']);
        Route::group(['prefix' => 'ekstrakurikuler'], function () {
            Route::get('/', [ReferensiController::class, 'ekstrakurikuler']);
        });
        Route::group(['prefix' => 'dudi'], function () {
            Route::get('/', [ReferensiController::class, 'dudi']);
            Route::post('/detil-dudi', [ReferensiController::class, 'detil_dudi']);
            Route::post('/anggota-prakerin', [ReferensiController::class, 'anggota_prakerin']);
        });
        Route::group(['prefix' => 'get-data'], function () {
            Route::post('/', [ReferensiController::class, 'get_data']);
        });
        Route::group(['prefix' => 'kompetensi-dasar'], function () {
            Route::get('/', [ReferensiController::class, 'kompetensi_dasar']);
            Route::post('/save', [ReferensiController::class, 'save_kd']);
            Route::post('/update', [ReferensiController::class, 'update_kd']);
        });
        Route::group(['prefix' => 'capaian-pembelajaran'], function () {
            Route::get('/', [ReferensiController::class, 'capaian_pembelajaran']);
            Route::post('/save', [ReferensiController::class, 'save_cp']);
            Route::post('/update', [ReferensiController::class, 'update_cp']);
        });
        Route::group(['prefix' => 'tujuan-pembelajaran'], function () {
            Route::get('/', [ReferensiController::class, 'tujuan_pembelajaran']);
            Route::post('/delete', [ReferensiController::class, 'hapus_tp']);
            Route::post('/save', [ReferensiController::class, 'save_tp']);
            Route::post('/cek-tp', [ReferensiController::class, 'cek_tp']);
        });
        Route::group(['prefix' => 'bobot-penilaian'], function () {
            Route::get('/', [ReferensiController::class, 'bobot_penilaian']);
            Route::post('/', [ReferensiController::class, 'bobot_penilaian']);
        });
        Route::group(['prefix' => 'ukk'], function () {
            Route::get('/', [ReferensiController::class, 'ukk']);
            Route::post('/update', [ReferensiController::class, 'update_ukk']);
            Route::post('/save', [ReferensiController::class, 'save_ukk']);
        });
        Route::get('/sikap', [ReferensiController::class, 'sikap']);
    });
    Route::group(['prefix' => 'penilaian'], function () {
        Route::post('/get-cp', [PenilaianController::class, 'get_cp']);
        Route::post('/get-nilai-akhir', [PenilaianController::class, 'get_nilai_akhir']);
        Route::post('/get-capaian-kompetensi', [PenilaianController::class, 'get_capaian_kompetensi']);
        Route::post('/simpan', [PenilaianController::class, 'simpan']);
        Route::post('/destroy', [PenilaianController::class, 'destroy']);
        Route::get('/nilai-sikap/{id?}', [PenilaianController::class, 'nilai_sikap']);
        Route::post('/upload-nilai', [PenilaianController::class, 'upload_nilai']);
    });
    Route::group(['prefix' => 'ukk'], function () {
        Route::get('/', [UkkController::class, 'index']);
        Route::post('/', [UkkController::class, 'index']);
        Route::post('/save', [UkkController::class, 'save']);
        Route::post('/hapus', [UkkController::class, 'hapus']);
        Route::post('/show', [UkkController::class, 'show']);
    });
    Route::group(['prefix' => 'projek'], function () {
        Route::get('/', [ProjekController::class, 'index']);
        Route::post('/save', [ProjekController::class, 'save']);
        Route::post('/hapus', [ProjekController::class, 'hapus']);
        Route::post('/show', [ProjekController::class, 'show']);
    });
    Route::group(['prefix' => 'cetak'], function () {
        Route::post('/bulk-rapor', [\App\Http\Controllers\CetakController::class, 'bulk_rapor']);
        Route::post('/bulk-rapor/queue', [\App\Http\Controllers\CetakController::class, 'bulk_rapor_queue']);
        Route::get('/bulk-rapor/status/{job_id}', [\App\Http\Controllers\CetakController::class, 'bulk_rapor_status']);
    });

    Route::group(['prefix' => 'walas'], function () {
        Route::get('/', [WalasController::class, 'index']);
        Route::post('/save', [WalasController::class, 'save']);
        Route::post('/get-data', [WalasController::class, 'get_data']);
        Route::post('/hapus', [WalasController::class, 'hapus']);
    });
    Route::group(['prefix' => 'praktik-kerja-lapangan'], function () {
        Route::get('/', [PklController::class, 'index']);
        Route::post('/get-data', [PklController::class, 'get_data']);
        Route::post('/save', [PklController::class, 'save']);
    });
    // Tanda tangan wali kelas di rapor (guru sendiri / Admin semua wali kelas)
    Route::group(['prefix' => 'ttd-guru'], function () {
        Route::get('/', [TtdGuruController::class, 'index']);
        Route::get('/semua', [TtdGuruController::class, 'semua']);
        Route::get('/pratinjau', [TtdGuruController::class, 'pratinjau']);
        Route::post('/unggah', [TtdGuruController::class, 'unggah']);
        Route::post('/setelan', [TtdGuruController::class, 'setelan']);
        Route::post('/hapus', [TtdGuruController::class, 'hapus']);
    });
    Route::group(['prefix' => 'monitoring'], function () {
        Route::get('/', [MonitoringController::class, 'index']);
        Route::post('/get-data', [MonitoringController::class, 'get_data']);
        Route::get('/usia-siswa', [\App\Http\Controllers\UsiaSiswaController::class, 'index']);
        Route::get('/usia-siswa/count', [\App\Http\Controllers\UsiaSiswaController::class, 'count']);
    });
    Route::group(['prefix' => 'admin/lihat-leger'], function () {
        Route::post('/rombel', [\App\Http\Controllers\LegerViewController::class, 'rombel']);
        Route::post('/data', [\App\Http\Controllers\LegerViewController::class, 'data']);
        Route::post('/summary', [\App\Http\Controllers\LegerViewController::class, 'summary']);
        Route::post('/mapel-summary', [\App\Http\Controllers\LegerViewController::class, 'mapelSummary']);
    });
    Route::group(['prefix' => 'rekap-eligible'], function () {
        Route::get('/', [\App\Http\Controllers\RekapEligibleController::class, 'index']);
        Route::get('/opsi', [\App\Http\Controllers\RekapEligibleController::class, 'opsi']);
        Route::get('/data', [\App\Http\Controllers\RekapEligibleController::class, 'data']);
        Route::get('/detail', [\App\Http\Controllers\RekapEligibleController::class, 'detail']);
        Route::post('/simpan-nilai', [\App\Http\Controllers\RekapEligibleController::class, 'simpan_nilai']);
        Route::post('/keputusan', [\App\Http\Controllers\RekapEligibleController::class, 'simpan_keputusan']);
    });
    Route::group(['prefix' => 'sepuluh-besar'], function () {
        Route::get('/', [\App\Http\Controllers\SepuluhBesarController::class, 'index']);
        Route::get('/data', [\App\Http\Controllers\SepuluhBesarController::class, 'data']);
    });
    Route::group(['prefix' => 'kesiapan-rapor'], function () {
        Route::get('/', [\App\Http\Controllers\KesiapanRaporController::class, 'index']);
        Route::get('/detail', [\App\Http\Controllers\KesiapanRaporController::class, 'detail']);
        Route::get('/walas', [\App\Http\Controllers\KesiapanRaporController::class, 'walas']);
    });
    Route::group(['prefix' => 'audit-anomali'], function () {
        Route::get('/', [\App\Http\Controllers\AuditAnomaliController::class, 'index']);
        Route::post('/fix', [\App\Http\Controllers\AuditAnomaliController::class, 'fix']);
    });
    Route::group(['prefix' => 'ketidakhadiran'], function () {
        Route::get('/rombel', [\App\Http\Controllers\KetidakhadiranExcelController::class, 'rombel']);
        Route::get('/list', [\App\Http\Controllers\KetidakhadiranExcelController::class, 'list']);
        Route::post('/import', [\App\Http\Controllers\KetidakhadiranExcelController::class, 'import']);
    });
    Route::group(['prefix' => 'pusat-ekskul'], function () {
        Route::get('/', [\App\Http\Controllers\PusatEkskulController::class, 'index']);
        Route::post('/simpan', [\App\Http\Controllers\PusatEkskulController::class, 'simpan']);
        Route::post('/simpan-bulk', [\App\Http\Controllers\PusatEkskulController::class, 'simpanBulk']);
    });
    Route::group(['prefix' => 'system-health'], function () {
        Route::get('/', [\App\Http\Controllers\SystemHealthController::class, 'index']);
        Route::get('/logs', [\App\Http\Controllers\SystemHealthController::class, 'logs']);
    });
    Route::group(['prefix' => 'audit-log'], function () {
        Route::get('/logs', [\App\Http\Controllers\AuditLogController::class, 'logs']);
        Route::get('/snapshots', [\App\Http\Controllers\AuditLogController::class, 'snapshots']);
        Route::get('/snapshots/{rombonganBelajarId}', [\App\Http\Controllers\AuditLogController::class, 'snapshotDiff']);
    });
    Route::get('/analisis-ketuntasan', [\App\Http\Controllers\AnalisisKetuntasanController::class, 'index']);
});
