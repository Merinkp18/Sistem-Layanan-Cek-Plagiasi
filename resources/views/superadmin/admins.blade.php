@extends('superadmin.layout', ['activePage' => 'admins'])

@section('title', 'Kelola Admin')
@section('breadcrumb', 'Kelola Admin')

@section('content')
    <div class="superadmin-admins-page">
        <header class="admin-page-heading">
            <div>
                <h1>Kelola Admin</h1>
                <p>Kelola akun Admin Perpustakaan yang menggunakan sistem SILACEK bersama.</p>
            </div>
        </header>

        @if (session('status'))
            <div class="superadmin-admin-notice" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="superadmin-admin-notice is-error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="superadmin-admin-notice is-error" role="alert">
                <p>Periksa kembali data yang dimasukkan.</p>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="admin-submissions-card superadmin-admin-card" aria-labelledby="create-admin-title">
            <header class="admin-submissions-heading">
                <div>
                    <h2 id="create-admin-title">Tambah Admin</h2>
                    <p>Akun baru dibuat dengan role Admin dan status aktif.</p>
                </div>
            </header>
            <form method="POST" action="{{ route('superadmin.admins.store') }}" class="superadmin-admin-form">
                @csrf
                <label>
                    <span>Nama lengkap</span>
                    <input name="nama" value="{{ old('nama') }}" maxlength="100" autocomplete="name" required>
                </label>
                <label>
                    <span>Username</span>
                    <input name="username" value="{{ old('username') }}" maxlength="50" autocomplete="username" required>
                </label>
                <label>
                    <span>Email <small>(opsional)</small></span>
                    <input name="email" type="email" value="{{ old('email') }}" maxlength="100" autocomplete="email">
                </label>
                <label>
                    <span>Password awal</span>
                    <input name="password" type="password" minlength="12" autocomplete="new-password" required>
                    <small>Minimal 12 karakter.</small>
                </label>
                <label>
                    <span>Konfirmasi password</span>
                    <input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required>
                </label>
                <div class="superadmin-admin-form-action">
                    <button class="admin-filter-button" type="submit">Tambah Admin</button>
                </div>
            </form>
        </section>

        <section class="admin-submissions-card superadmin-admin-card" aria-labelledby="admin-list-title">
            <header class="admin-submissions-heading">
                <div>
                    <h2 id="admin-list-title">Daftar Admin Perpustakaan</h2>
                    <p>{{ number_format($admins->total()) }} akun</p>
                </div>
            </header>

            <form method="GET" action="{{ route('superadmin.admins.index') }}" class="superadmin-admin-filter">
                <label>
                    <span>Cari akun</span>
                    <input name="search" value="{{ $search }}" maxlength="100" placeholder="Nama, username, atau email">
                </label>
                <label>
                    <span>Status</span>
                    <select name="status">
                        <option value="">Semua status</option>
                        <option value="active" @selected($statusFilter === 'active')>Aktif</option>
                        <option value="inactive" @selected($statusFilter === 'inactive')>Nonaktif</option>
                    </select>
                </label>
                <button class="admin-filter-button" type="submit">Terapkan</button>
                @if ($search !== '' || $statusFilter !== '')
                    <a class="admin-user-cancel" href="{{ route('superadmin.admins.index') }}">Reset</a>
                @endif
            </form>

            @if ($admins->isEmpty())
                <p class="admin-users-empty">Belum ada akun Admin yang sesuai dengan pencarian.</p>
            @else
                <div class="admin-submissions-scroll">
                    <table class="admin-submissions-table superadmin-admin-table">
                        <thead>
                            <tr>
                                <th scope="col">No.</th>
                                <th scope="col">Nama</th>
                                <th scope="col">Username</th>
                                <th scope="col">Email</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($admins as $admin)
                                <tr>
                                    <td>{{ $admins->firstItem() + $loop->index }}</td>
                                    <td><strong>{{ $admin->nama }}</strong></td>
                                    <td>{{ $admin->username }}</td>
                                    <td>{{ $admin->email ?: 'Belum diatur' }}</td>
                                    <td>
                                        <span class="superadmin-admin-status {{ $admin->is_active ? 'is-active' : 'is-inactive' }}">
                                            {{ $admin->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="superadmin-admin-actions">
                                            <a class="admin-user-approve" href="#edit-admin-{{ $admin->id_admin }}">Edit</a>
                                            <a class="admin-user-reset" href="#reset-admin-{{ $admin->id_admin }}">Reset password</a>
                                            <form method="POST" action="{{ route('superadmin.admins.status', $admin->id_admin) }}" onsubmit="return confirm('Yakin mengubah status akun Admin ini?')">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="version" value="{{ $admin->version }}">
                                                <button class="{{ $admin->is_active ? 'admin-user-reject' : 'admin-user-approve' }}" type="submit">
                                                    {{ $admin->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @include('admin.partials.table-pagination', ['paginator' => $admins, 'label' => 'Halaman daftar Admin'])
            @endif
        </section>
    </div>

    @foreach ($admins as $admin)
        <div class="admin-user-approval-modal superadmin-admin-modal" id="edit-admin-{{ $admin->id_admin }}" role="dialog" aria-modal="true" aria-labelledby="edit-admin-title-{{ $admin->id_admin }}" tabindex="-1">
            <section class="admin-user-approval-panel">
                <header>
                    <span class="admin-user-modal-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m14 5 5 5M4 20l4.5-1 10-10a2.1 2.1 0 0 0-3-3l-10 10L4 20Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <div><h2 id="edit-admin-title-{{ $admin->id_admin }}">Edit Admin</h2><p>Perubahan hanya berlaku untuk akun dengan role Admin.</p></div>
                    <a class="admin-user-modal-close" href="#admin-list-title" aria-label="Tutup dialog">&times;</a>
                </header>
                <form method="POST" action="{{ route('superadmin.admins.update', $admin->id_admin) }}" class="superadmin-admin-edit-form">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="target_admin_id" value="{{ $admin->id_admin }}">
                    <input type="hidden" name="version" value="{{ $admin->version }}">
                    <label>
                        <span>Nama lengkap</span>
                        <input name="nama" value="{{ old('target_admin_id') == $admin->id_admin ? old('nama', $admin->nama) : $admin->nama }}" maxlength="100" required>
                    </label>
                    <label>
                        <span>Username</span>
                        <input name="username" value="{{ old('target_admin_id') == $admin->id_admin ? old('username', $admin->username) : $admin->username }}" maxlength="50" required>
                    </label>
                    <label>
                        <span>Email <small>(opsional)</small></span>
                        <input name="email" type="email" value="{{ old('target_admin_id') == $admin->id_admin ? old('email', $admin->email) : $admin->email }}" maxlength="100">
                    </label>
                    <footer>
                        <a class="admin-user-cancel" href="#admin-list-title">Batal</a>
                        <button class="admin-user-approve" type="submit">Simpan Perubahan</button>
                    </footer>
                </form>
            </section>
        </div>

        <div class="admin-user-approval-modal superadmin-admin-modal" id="reset-admin-{{ $admin->id_admin }}" role="dialog" aria-modal="true" aria-labelledby="reset-admin-title-{{ $admin->id_admin }}" tabindex="-1">
            <section class="admin-user-approval-panel">
                <header>
                    <span class="admin-user-modal-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M7.5 10V7.5a4.5 4.5 0 0 1 9 0V10m-11 0h13v11h-13V10Zm6.5 4v3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                    <div><h2 id="reset-admin-title-{{ $admin->id_admin }}">Reset password Admin</h2><p>Atur password baru untuk {{ $admin->nama }} ({{ $admin->username }}).</p></div>
                    <a class="admin-user-modal-close" href="#admin-list-title" aria-label="Tutup dialog">&times;</a>
                </header>
                <form method="POST" action="{{ route('superadmin.admins.password.update', $admin->id_admin) }}" class="superadmin-admin-edit-form">
                    @csrf
                    <input type="hidden" name="target_admin_id" value="{{ $admin->id_admin }}">
                    <input type="hidden" name="version" value="{{ $admin->version }}">
                    <label>
                        <span>Password baru</span>
                        <input name="password" type="password" minlength="12" autocomplete="new-password" required>
                        <small>Minimal 12 karakter.</small>
                    </label>
                    <label>
                        <span>Konfirmasi password</span>
                        <input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required>
                    </label>
                    <footer>
                        <a class="admin-user-cancel" href="#admin-list-title">Batal</a>
                        <button class="admin-user-approve" type="submit">Simpan Password Baru</button>
                    </footer>
                </form>
                @if ($admin->email)
                    <form method="POST" action="{{ route('superadmin.admins.password-reset', $admin->id_admin) }}" class="superadmin-admin-edit-form superadmin-admin-email-reset" onsubmit="return confirm('Kirim tautan reset password ke email akun Admin ini?')">
                        @csrf
                        <input type="hidden" name="version" value="{{ $admin->version }}">
                        <p>Atau kirim tautan reset ke <strong>{{ $admin->email }}</strong>.</p>
                        <footer><button class="admin-user-reset" type="submit">Kirim tautan lewat email</button></footer>
                    </form>
                @else
                    <p class="superadmin-admin-email-reset-note">Email belum diatur. Reset password dapat dilakukan langsung di atas.</p>
                @endif
            </section>
        </div>
    @endforeach
@endsection
