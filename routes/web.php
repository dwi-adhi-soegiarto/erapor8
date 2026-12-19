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
    Route::get('/leger-nilai-kurmer/{rombongan_belajar_id}/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_kurmer'])->middleware('signed')->name('unduh-leger-nilai-kurmer');
    Route::get('/leger-nilai-bulk/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_bulk_semua'])->middleware('signed')->name('unduh-leger-nilai-bulk-semua');
    Route::get('/leger-nilai-akhir/{rombongan_belajar_id}/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_akhir'])->middleware('signed')->name('unduh-leger-nilai-akhir');
    Route::get('/leger-nilai-akhir-bulk/{sekolah_id}/{semester_id}', [DownloadController::class, 'unduh_leger_nilai_akhir_bulk'])->middleware('signed')->name('unduh-leger-nilai-akhir-bulk');

    Route::get('/pengguna/{data}/{sekolah_id}/{semester_id}', [DownloadController::class, 'pengguna'])->middleware('signed')->name('unduh-pengguna');
    // /backup/{folder}/{filename} DIHAPUS: berkas backup database bisa diunduh tanpa login. Gantinya api/setting/unduh-backup (Admin).
});
Route::group(['prefix' => 'cetak'], function () {
    Route::get('/sertifikat/{anggota_rombel_id}/{rencana_ukk_id}', [CetakController::class, 'sertifikat'])->middleware('signed')->name('sertifikat');
    Route::get('/rapor-cover/{anggota_rombel_id}/{rombongan_belajar_id?}', [CetakController::class, 'rapor_cover'])->middleware('signed')->name('rapor-cover');
    Route::get('/rapor-semester/{anggota_rombel_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_semester'])->middleware('signed')->name('rapor-semester');
    Route::get('/rapor-nilai-akhir/{anggota_rombel_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_nilai_akhir'])->middleware('signed')->name('rapor-nilai-akhir');
    Route::get('/rapor-p5/{anggota_rombel_id}/{semester_id}', [CetakController::class, 'rapor_p5'])->middleware('signed')->name('rapor-p5');
    Route::get('/rapor-pkl/{peserta_didik_id}/{pkl_id}/{guru_id}/{semester_id}', [CetakController::class, 'rapor_pkl'])->middleware('signed')->name('rapor_pkl');
    Route::get('/rapor-akademik/{peserta_didik_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_akademik'])->middleware('signed')->name('rapor-akademik');
    Route::get('/rapor-cover/{peserta_didik_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_cover'])->middleware('signed')->name('rapor-cover-new');
    Route::get('/rapor-pelengkap/{peserta_didik_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_pelengkap'])->middleware('signed')->name('rapor-pelengkap');
    // Bulk rapor routes
    Route::post('/bulk-rapor', [CetakController::class, 'bulk_rapor'])->name('bulk-rapor');
    Route::post('/bulk-rapor/queue', [CetakController::class, 'bulk_rapor_queue'])->name('bulk-rapor-queue');
    Route::get('/bulk-rapor/status/{job_id}', [CetakController::class, 'bulk_rapor_status'])->name('bulk-rapor-status');
    Route::get('/bulk-rapor/download/{job_id}', [CetakController::class, 'bulk_rapor_download'])->middleware('signed')->name('bulk-rapor-download');
    
    //Route::get('/rapor-akademik/{anggota_rombel_id}/{sekolah_id}/{semester_id}', [CetakController::class, 'rapor_akademik'])->name('rapor-akademik');
});
Route::group(['prefix' => 'auth/google'], function () {
    Route::get('/redirect', [SocialAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/callback', [SocialAuthController::class, 'callback'])->name('auth.google.callback');
});
Route::get('{any?}', function() {
    return view('application');
})->where('any', '.*');
