<?php

namespace App\Services;

class FcgidTimeoutService
{
    public const DEFAULT_CONFIG_PATH = 'C:\\eRaporSMK\\webserver\\conf\\extra\\httpd-fcgid.conf';
    public const DEFAULT_SCRIPT_PATH = 'C:\\eRaporSMK\\custom-tools\\optimize-fcgid-timeout.bat';
    public const OPTIMAL_IO_TIMEOUT = 300;
    public const OPTIMAL_CONNECT_TIMEOUT = 30;
    public const DEFAULT_IO_TIMEOUT = 40;
    public const DEFAULT_CONNECT_TIMEOUT = 10;

    private string $configPath;

    public function __construct(?string $configPath = null)
    {
        $this->configPath = $configPath ?: self::DEFAULT_CONFIG_PATH;
    }

    public function getStatus(): array
    {
        if (! is_file($this->configPath) || ! is_readable($this->configPath)) {
            return [
                'config_exists' => false,
                'config_path' => $this->configPath,
                'script_path' => self::DEFAULT_SCRIPT_PATH,
                'io_timeout' => null,
                'connect_timeout' => null,
                'is_optimal' => false,
            ];
        }

        $content = file_get_contents($this->configPath);
        $ioTimeout = $this->extractDirective($content, 'FcgidIOTimeout');
        $connectTimeout = $this->extractDirective($content, 'FcgidConnectTimeout');

        return [
            'config_exists' => true,
            'config_path' => $this->configPath,
            'script_path' => self::DEFAULT_SCRIPT_PATH,
            'io_timeout' => $ioTimeout,
            'connect_timeout' => $connectTimeout,
            'is_optimal' => $ioTimeout !== null && $ioTimeout >= self::OPTIMAL_IO_TIMEOUT,
        ];
    }

    public function apply(bool $restore = false): array
    {
        $ioTimeout = $restore ? self::DEFAULT_IO_TIMEOUT : self::OPTIMAL_IO_TIMEOUT;
        $connectTimeout = $restore ? self::DEFAULT_CONNECT_TIMEOUT : self::OPTIMAL_CONNECT_TIMEOUT;

        if (! is_file($this->configPath)) {
            return [
                'ok' => false,
                'color' => 'warning',
                'title' => 'File Tidak Ditemukan',
                'text' => "File konfigurasi {$this->configPath} tidak ditemukan di server ini.",
                'status' => $this->getStatus(),
            ];
        }

        if (! is_writable($this->configPath)) {
            return [
                'ok' => false,
                'color' => 'warning',
                'title' => 'Butuh Akses Administrator',
                'text' => 'Aplikasi web tidak memiliki izin menulis ke httpd-fcgid.conf. Silakan klik kanan lalu Run as administrator pada ' . self::DEFAULT_SCRIPT_PATH . '.',
                'status' => $this->getStatus(),
            ];
        }

        $original = file_get_contents($this->configPath);
        if ($original === false) {
            return [
                'ok' => false,
                'color' => 'error',
                'title' => 'Gagal Membaca Konfigurasi',
                'text' => 'Tidak dapat membaca isi file httpd-fcgid.conf.',
                'status' => $this->getStatus(),
            ];
        }

        $updated = $this->replaceOrInsertDirective($original, 'FcgidIOTimeout', $ioTimeout);
        $updated = $this->replaceOrInsertDirective($updated, 'FcgidConnectTimeout', $connectTimeout);

        if ($updated === $original) {
            return [
                'ok' => true,
                'color' => 'success',
                'title' => 'Sudah Sesuai',
                'text' => "Nilai timeout sudah diatur (FcgidIOTimeout={$ioTimeout}, FcgidConnectTimeout={$connectTimeout}).",
                'backup_path' => null,
                'restart_required' => false,
                'status' => $this->getStatus(),
            ];
        }

        $backupPath = $this->configPath . '.bak_' . date('Ymd_His');
        if (! @copy($this->configPath, $backupPath)) {
            return [
                'ok' => false,
                'color' => 'warning',
                'title' => 'Gagal Membuat Backup',
                'text' => 'Gagal membuat backup sebelum mengubah httpd-fcgid.conf. Silakan jalankan ' . self::DEFAULT_SCRIPT_PATH . ' sebagai Administrator.',
                'status' => $this->getStatus(),
            ];
        }

        $written = @file_put_contents($this->configPath, $updated);
        if ($written === false) {
            return [
                'ok' => false,
                'color' => 'warning',
                'title' => 'Gagal Menyimpan Perubahan',
                'text' => 'Tidak dapat menyimpan perubahan ke httpd-fcgid.conf. Silakan jalankan ' . self::DEFAULT_SCRIPT_PATH . ' sebagai Administrator.',
                'backup_path' => $backupPath,
                'status' => $this->getStatus(),
            ];
        }

        $label = $restore ? 'dikembalikan ke bawaan' : 'dioptimalkan';

        return [
            'ok' => true,
            'color' => 'success',
            'title' => 'Berhasil Diperbarui',
            'text' => "Timeout {$label} (FcgidIOTimeout={$ioTimeout}, FcgidConnectTimeout={$connectTimeout}). Silakan restart service eRaporSMKWebSrv (atau jalankan " . self::DEFAULT_SCRIPT_PATH . ') agar perubahan aktif.',
            'backup_path' => $backupPath,
            'restart_required' => true,
            'status' => $this->getStatus(),
        ];
    }

    private function extractDirective(string $content, string $directive): ?int
    {
        if (preg_match('/^\s*' . preg_quote($directive, '/') . '\s+(\d+)/m', $content, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    private function replaceOrInsertDirective(string $content, string $directive, int $value): string
    {
        $pattern = '/^(\s*' . preg_quote($directive, '/') . '\s+)\d+/m';
        if (preg_match($pattern, $content)) {
            return (string) preg_replace($pattern, '${1}' . $value, $content, 1);
        }

        return (string) preg_replace('/(<IfModule\s+fcgid_module>)/i', "$1\r\n\t{$directive} {$value}", $content, 1);
    }
}
