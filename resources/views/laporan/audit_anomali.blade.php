@php
    $ringkasan = $hasil['ringkasan'] ?? [];
    $kategori = $hasil['kategori'] ?? [];
@endphp
<table>
    <tr>
        <td colspan="6" style="font-weight: bold; font-size: 14px;">
            LAPORAN AUDIT ANOMALI NILAI &amp; MAPEL LINTAS SEMESTER
        </td>
    </tr>
    <tr>
        <td colspan="6">
            {{ $sekolah->nama ?? '-' }} | Semester: {{ $hasil['semester_id'] ?? '-' }} |
            Total Temuan: {{ $ringkasan['total_anomali'] ?? 0 }}
            (Tinggi: {{ $ringkasan['tinggi'] ?? 0 }}, Sedang: {{ $ringkasan['sedang'] ?? 0 }}, Info: {{ $ringkasan['info'] ?? 0 }})
        </td>
    </tr>
    <tr><td colspan="6"></td></tr>
    <thead>
        <tr>
            <th style="font-weight: bold; border: 1px solid #000;">No</th>
            <th style="font-weight: bold; border: 1px solid #000;">Kategori</th>
            <th style="font-weight: bold; border: 1px solid #000;">Level</th>
            <th style="font-weight: bold; border: 1px solid #000;">Semester</th>
            <th style="font-weight: bold; border: 1px solid #000;">Rombel</th>
            <th style="font-weight: bold; border: 1px solid #000;">Subjek &amp; Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @php $no = 1; @endphp
        @foreach ($kategori as $k)
            @foreach ($k['items'] ?? [] as $item)
                <tr>
                    <td style="border: 1px solid #000;">{{ $no++ }}</td>
                    <td style="border: 1px solid #000;">{{ $k['label'] }}</td>
                    <td style="border: 1px solid #000;">{{ strtoupper($k['level']) }}</td>
                    <td style="border: 1px solid #000;">{{ $item['semester_id'] ?? '-' }}</td>
                    <td style="border: 1px solid #000;">{{ $item['rombel'] ?? '-' }}</td>
                    <td style="border: 1px solid #000;">{{ $item['subjek'] ?? '-' }} — {{ $item['keterangan'] ?? '-' }}</td>
                </tr>
            @endforeach
        @endforeach
        @if ($no === 1)
            <tr>
                <td colspan="6" style="border: 1px solid #000;">Tidak ada anomali terdeteksi.</td>
            </tr>
        @endif
    </tbody>
</table>
