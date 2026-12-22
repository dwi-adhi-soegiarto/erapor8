<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CetakController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\SocialAuthController;
//http://erapor7.test/downloads/template-sumatif-lingkup-materi/eced7be6-7317-4b77-80cc-a47c76d894cd
Route::group(['prefix' => 'downloads'], function () {
    Route::get('/template-tp/{id?}/{rombongan_belajar_id?}/{pembelajaran_id?}', [DownloadController::class, 'template_tp']);
    Route::get('/template-sumatif-lingkup-materi/{pembelajaran_id?}', [DownloadController::class, 'template_sumatif_lingkup_materi'])->name('template-sumatif-lingkup-materi');
    Route::get('/template-sumatif-akhir-semester/{pembelajaran_id?}', [DownloadController::class, 'template_sumatif_akhir_semester'])->name('template-sumatif-akhir-semester');
    Route::get('/template-nilai-akhir/{pembelajaran_id?}', [DownloadController::class, 'template_nilai_akhir'])->name('template-nilai-akhir');
    Route::get('/leger-nilai-kurmer/{rombongan_belajar_id}/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_kurmer'])->middleware('signed:relative')->name('unduh-leger-nilai-kurmer');
    Route::get('/leger-nilai-bulk/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_bulk_semua'])->middleware('signed:relative')->name('unduh-leger-nilai-bulk-semua');
    Route::get('/leger-nilai-akhir/{rombongan_belajar_id}/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_akhir'])->middleware('signed:relative')->name('unduh-leger-nilai-akhir');
    Route::get('/leger-nilai-akhir-bulk/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_akhir_bulk'])->middleware('signed:relative')->name('unduh-leger-nilai-akhir-bulk');
    Route::get('/rekap-eligible/{sekolah_id}', [\App\Http\Controllers\RekapEligibleController::class, 'excel'])->middleware('signed:relative')->name('rekap-eligible-excel');
    Route::get('/rekap-pdss/{sekolah_id}', [\App\Http\Controllers\RekapEligibleController::class, 'exportPdss'])->middleware('signed:relative')->name('rekap-pdss-excel');
    Route::get('/audit-anomali/{sekolah_id}/{semester_id}', [\App\Http\Controllers\AuditAnomaliController::class, 'excel'])->middleware('signed:relative')->name('audit-anomali-excel');
    Route::get('/ketidakhadiran-template/{rombongan_belajar_id}/{semester_id}', [\App\Http\Controllers\KetidakhadiranExcelController::class, 'template'])->middleware('signed:relative')->name('ketidakhadiran-template');
    Route::get('/pusat-ekskul/{sekolah_id}/{semester_id}', [\App\Http\Controllers\PusatEkskulController::class, 'export'])->middleware('signed:relative')->name('pusat-ekskul-excel');
    Route::get('/system-log', [\App\Http\Controllers\SystemHealthController::class, 'downloadLog'])->middleware('signed:relative')->name('system-log-download');
    Route::get('/sepuluh-besar/{sekolah_id}', [\App\Http\Controllers\SepuluhBesarController::class, 'excel'])->middleware('signed:relative')->name('sepuluh-besar-excel');

    Route::get('/pengguna/{data}/{sekolah_id}/{semester_id}', [DownloadController::class, 'pengguna'])->middleware('signed:relative')->name('unduh-pengguna');
    // /backup/{folder}/{filename} DIHAPUS: berkas backup database bisa diunduh tanpa login. Gantinya api/setting/unduh-backup (Admin).
});
Route::group(['prefix' => 'cetak'], function () {
    Route::get('/sertifikat/{anggota_rombel_id}/{rencana_ukk_id}', [CetakController::class, 'sertifikat'])->middleware('signed:relative')->name('sertifikat');
    Route::get('/rapor-cover/{anggota_rombel_id}/{rombongan_belajar_id?}', [CetakController::class, 'rapor_cover'])->middleware('signed:relative')->name('rapor-cover');
    Route::get('/rapor-semester/{anggota_rombel_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_semester'])->middleware('signed:relative')->name('rapor-semester');
    Route::get('/rapor-nilai-akhir/{anggota_rombel_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_nilai_akhir'])->middleware('signed:relative')->name('rapor-nilai-akhir');
    Route::get('/rapor-p5/{anggota_rombel_id}/{semester_id}', [CetakController::class, 'rapor_p5'])->middleware('signed:relative')->name('rapor-p5');
    Route::get('/rapor-pkl/{peserta_didik_id}/{pkl_id}/{guru_id}/{semester_id}', [CetakController::class, 'rapor_pkl'])->middleware('signed:relative')->name('rapor_pkl');
    Route::get('/rapor-akademik/{peserta_didik_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_akademik'])->middleware('signed:relative')->name('rapor-akademik');
    Route::get('/rapor-cover/{peserta_didik_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_cover'])->middleware('signed:relative')->name('rapor-cover-new');
    Route::get('/rapor-pelengkap/{peserta_didik_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_pelengkap'])->middleware('signed:relative')->name('rapor-pelengkap');
    // Bulk rapor routes
    Route::post('/bulk-rapor', [CetakController::class, 'bulk_rapor'])->name('bulk-rapor');
    Route::post('/bulk-rapor/queue', [CetakController::class, 'bulk_rapor_queue'])->name('bulk-rapor-queue');
    Route::get('/bulk-rapor/status/{job_id}', [CetakController::class, 'bulk_rapor_status'])->name('bulk-rapor-status');
    Route::get('/bulk-rapor/download/{job_id}', [CetakController::class, 'bulk_rapor_download'])->middleware('signed:relative')->name('bulk-rapor-download');
    Route::get('/sepuluh-besar/{sekolah_id}', [\App\Http\Controllers\SepuluhBesarController::class, 'pdf'])->middleware('signed:relative')->name('sepuluh-besar-pdf');
    
    //Route::get('/rapor-akademik/{anggota_rombel_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_akademik'])->name('rapor-akademik');
});
Route::group(['prefix' => 'auth/google'], function () {
    Route::get('/redirect', [SocialAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/callback', [SocialAuthController::class, 'callback'])->name('auth.google.callback');
});
Route::get('{any?}', function() {
    return view('application');
})->where('any', '.*');
