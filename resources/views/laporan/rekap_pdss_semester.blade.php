@php
    $kunci = $semesterKolom['kunci'] ?? '';
    $label = $semesterKolom['label'] ?? $kunci;
    $siswa = $hasil['siswa'] ?? [];

    // Kumpulkan daftar unik mapel yang muncul pada semester ini
    $mapelList = [];
    foreach ($siswa as $row) {
        foreach ($row['detail_mapel'] ?? [] as $m) {
            $namaMapel = (string) ($m['nama'] ?? '');
            if ($namaMapel !== '' && array_key_exists($kunci, $m['nilai'] ?? []) && $m['nilai'][$kunci] !== null) {
                $mapelList[$namaMapel] = $namaMapel;
            }
        }
    }
    $mapelCols = array_values($mapelList);
    $totalKolom = 5 + count($mapelCols);
@endphp
<table>
    <tr>
        <td colspan="{{ $totalKolom }}" style="font-weight: bold; font-size: 14px;">
            REKAP NILAI PDSS — {{ strtoupper($label) }} ({{ $semesterKolom['keterangan'] ?? '' }})
        </td>
    </tr>
    <tr>
        <td colspan="{{ $totalKolom }}">
            {{ $sekolah->nama ?? '-' }} |
            Jurusan: {{ $hasil['jurusan']['nama'] ?? '-' }} |
            Tingkat: {{ $hasil['tingkat'] ?? '-' }}
            @if (!empty($hasil['filter_rombel_nama']))
                | Rombel: {{ $hasil['filter_rombel_nama'] }}
            @endif
        </td>
    </tr>
    <tr><td colspan="{{ $totalKolom }}"></td></tr>
    <thead>
        <tr>
            <th style="font-weight: bold; border: 1px solid #000;">Peringkat</th>
            <th style="font-weight: bold; border: 1px solid #000;">NISN</th>
            <th style="font-weight: bold; border: 1px solid #000;">NIS</th>
            <th style="font-weight: bold; border: 1px solid #000;">Nama Peserta Didik</th>
            <th style="font-weight: bold; border: 1px solid #000;">Rombel</th>
            @foreach ($mapelCols as $nm)
                <th style="font-weight: bold; border: 1px solid #000;">{{ $nm }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($siswa as $row)
            @php
                $nilaiMap = [];
                foreach ($row['detail_mapel'] ?? [] as $m) {
                    $nm = (string) ($m['nama'] ?? '');
                    if ($nm !== '' && array_key_exists($kunci, $m['nilai'] ?? [])) {
                        $nilaiMap[$nm] = $m['nilai'][$kunci];
                    }
                }
            @endphp
            <tr>
                <td style="border: 1px solid #000;">{{ $row['peringkat'] ?? '-' }}</td>
                <td style="border: 1px solid #000;">{{ $row['nisn'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['no_induk'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['nama'] }}</td>
                <td style="border: 1px solid #000;">{{ $row['rombel'] }}</td>
                @foreach ($mapelCols as $nm)
                    @php $v = $nilaiMap[$nm] ?? null; @endphp
                    <td style="border: 1px solid #000;">{{ $v !== null ? number_format((float) $v, 2, '.', '') : '' }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
