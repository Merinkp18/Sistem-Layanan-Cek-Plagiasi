@extends('superadmin.layout', ['activePage' => 'admins'])

@section('title', 'Data Berubah')
@section('breadcrumb', 'Kelola Admin')

@section('content')
    <section class="admin-chart-card" role="alert">
        <header class="admin-chart-heading">
            <div>
                <h1>Data Admin sudah berubah</h1>
                <p>Perubahan tidak disimpan. Muat ulang daftar dan periksa data terbaru sebelum mencoba kembali.</p>
            </div>
        </header>
        <a class="admin-export" href="{{ route('superadmin.admins.index') }}">Kembali ke daftar Admin</a>
    </section>
@endsection
