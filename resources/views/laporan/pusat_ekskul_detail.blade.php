<table>
  <tr>
    <th colspan="8" style="font-weight: bold;">DETAIL NILAI EKSTRAKURIKULER SISWA — {{ $semesterNama }}</th>
  </tr>
  <tr>
    <th>NO</th>
    <th>EKSTRAKURIKULER</th>
    <th>PEMBINA</th>
    <th>KELAS</th>
    <th>NISN</th>
    <th>NAMA SISWA</th>
    <th>NILAI</th>
    <th>DESKRIPSI</th>
  </tr>
  @foreach($items as $idx => $row)
    <tr>
      <td>{{ $idx + 1 }}</td>
      <td>{{ $row['nama_ekskul'] }}</td>
      <td>{{ $row['pembina_nama'] }}</td>
      <td>{{ $row['kelas_nama'] }}</td>
      <td>{{ $row['nisn'] }}</td>
      <td>{{ $row['siswa_nama'] }}</td>
      <td>{{ $row['nilai'] ?? '-' }}</td>
      <td>{{ $row['deskripsi_ekskul'] ?: '-' }}</td>
    </tr>
  @endforeach
</table>
