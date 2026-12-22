<table>
  <tr>
    <th colspan="6" style="font-weight: bold;">REKAP NILAI EKSTRAKURIKULER — {{ $semesterNama }}</th>
  </tr>
  <tr>
    <td colspan="6">Total Ekskul: {{ $summary['total_ekskul'] ?? 0 }} | Total Anggota: {{ $summary['total_anggota'] ?? 0 }} | Sudah Dinilai: {{ $summary['sudah_dinilai'] ?? 0 }} | Belum Dinilai: {{ $summary['belum_dinilai'] ?? 0 }} ({{ $summary['persen'] ?? 0 }}%)</td>
  </tr>
  <tr>
    <th>NO</th>
    <th>NAMA EKSTRAKURIKULER</th>
    <th>PEMBINA</th>
    <th>TOTAL ANGGOTA</th>
    <th>SUDAH DINILAI</th>
    <th>BELUM DINILAI</th>
  </tr>
  @foreach($ringkasan as $idx => $row)
    <tr>
      <td>{{ $idx + 1 }}</td>
      <td>{{ $row['nama_ekskul'] }}</td>
      <td>{{ $row['pembina_nama'] }}</td>
      <td>{{ $row['total_anggota'] }}</td>
      <td>{{ $row['sudah_dinilai'] }}</td>
      <td>{{ $row['belum_dinilai'] }}</td>
    </tr>
  @endforeach
</table>
