<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Lengkapi Profil | SILACEK</title>
    @vite(['resources/css/app.css'])
</head>
<body class="application-page">
    <header class="application-header">
        <a class="application-brand" href="{{ route('dashboard') }}">
            <svg viewBox="0 0 32 26" fill="none" aria-hidden="true"><path d="M2 3.5c5.4-1.4 10-.6 14 2.5v17c-4-3.1-8.6-3.9-14-2.5v-17ZM30 3.5c-5.4-1.4-10-.6-14 2.5v17c4-3.1 8.6-3.9 14-2.5v-17Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M16 6v17" stroke="currentColor" stroke-width="1.8"/></svg>
            <span>SILACEK</span>
        </a>
        <span class="application-user"><span class="user-avatar" aria-hidden="true">{{ mb_substr($actorName, 0, 1) }}</span>{{ $actorName }}</span>
    </header>

    <main class="profile-completion-main">
        <header class="application-title">
            <p class="eyebrow">Langkah awal</p>
            <h1>Lengkapi Profil</h1>
            <p>{{ $isComplete ? 'Perbarui data diri dan bukti akun resmi yang digunakan pada pengajuan.' : 'Lengkapi data diri dan bukti mengikuti akun resmi sebelum menggunakan layanan SILACEK.' }}</p>
        </header>

        @if ($errors->any())
            <div class="submission-alert" role="alert">
                <strong>Profil belum dapat disimpan. Periksa kembali data berikut:</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="profile-card profile-completion-card">
            <div class="profile-card-heading">
                <span class="profile-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2"/><path d="M5 20c.4-3.6 2.8-5.5 7-5.5s6.6 1.9 7 5.5H5Z"/></svg></span>
                <div><h2>Data Pengaju</h2><p>{{ $actorRole === 'dosen' ? 'NIP dan jenis pengguna terhubung dengan akun Portal. Isi nama lengkap dan data kontak Anda.' : 'Nama, identitas, dan jenis pengguna terhubung dengan akun login.' }}</p></div>
            </div>

            <form method="POST" action="{{ route('applicant-profile.complete.store') }}" class="profile-form" enctype="multipart/form-data">
                @csrf
                <div class="profile-fields">
                    <div class="profile-field">
                        <label for="actor_name">Nama Lengkap</label>
                        @if ($actorRole === 'dosen')
                            <input id="actor_name" name="nama_lengkap" type="text" value="{{ old('nama_lengkap', $profile->nama_lengkap ?? '') }}" maxlength="100" autocomplete="name" required>
                            @error('nama_lengkap') <span class="field-error">{{ $message }}</span> @enderror
                        @else
                            <input id="actor_name" type="text" value="{{ $actorName }}" readonly>
                        @endif
                    </div>
                    <div class="profile-field">
                        <label for="actor_identity">{{ $actorRole === 'dosen' ? 'NIP' : 'NIM / NIP' }}</label>
                        <input id="actor_identity" type="text" value="{{ $actorIdentity }}" readonly>
                    </div>
                    <div class="profile-field">
                        <label for="actor_role">Jenis Pengguna</label>
                        <input id="actor_role" type="text" value="{{ $actorRole === 'staff' ? 'Pegawai' : ucfirst($actorRole) }}" readonly>
                    </div>
                    <div class="profile-field">
                        <label for="email">Email <span>*</span></label>
                        <input id="email" name="email" type="email" value="{{ old('email', $defaultEmail) }}" maxlength="100" autocomplete="email" required>
                        @error('email') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="profile-field">
                        <label for="no_hp">Nomor Handphone / WhatsApp <span>*</span></label>
                        <input id="no_hp" name="no_hp" type="tel" value="{{ old('no_hp', $defaultPhone) }}" maxlength="20" autocomplete="tel" placeholder="Contoh: 081234567890" required>
                        @error('no_hp') <span class="field-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="profile-field">
                        @if ($actorRole === 'dosen')
                            <label for="jurusan">Institusi</label>
                            <input id="jurusan" name="jurusan" type="text" value="{{ $defaultDepartment }}" readonly>
                        @else
                            <label for="jurusan">Program Studi / Unit <span>*</span></label>
                            <input id="jurusan" name="jurusan" type="text" value="{{ old('jurusan', $defaultDepartment) }}" maxlength="100" required>
                            @error('jurusan') <span class="field-error">{{ $message }}</span> @enderror
                        @endif
                    </div>
                </div>

                <div class="profile-social-section">
                    <div>
                        <h2>Bukti Mengikuti Akun Resmi</h2>
                        <p>Ikuti akun berikut, lalu unggah screenshot yang memperlihatkan status mengikuti. JPG atau PNG, maksimal 2 MB per file.</p>
                    </div>
                    <div class="profile-social-grid">
                        @foreach ([
                            'ss_ig_perpus' => ['label' => 'Instagram Perpustakaan', 'account' => $socialAccounts['instagram_library'] ?? ''],
                            'ss_ig_cinta_pustaka' => ['label' => 'Instagram Cinta Pustaka', 'account' => $socialAccounts['instagram_cinta_pustaka'] ?? ''],
                            'ss_tiktok_cinta_pustaka' => ['label' => 'TikTok Cinta Pustaka', 'account' => $socialAccounts['tiktok_cinta_pustaka'] ?? ''],
                        ] as $field => $item)
                            @php
                                $savedPath = $profile->{$field} ?? null;
                                $savedFileExists = is_string($savedPath) && \Illuminate\Support\Facades\Storage::disk('local')->exists($savedPath);
                            @endphp
                            <div class="profile-social-item">
                                <label for="{{ $field }}">{{ $item['label'] }} <span>*</span></label>
                                @if ($item['account'] !== '')
                                    <a href="{{ $item['account'] }}" target="_blank" rel="noopener noreferrer">{{ parse_url($item['account'], PHP_URL_HOST) }}{{ parse_url($item['account'], PHP_URL_PATH) }}</a>
                                @endif
                                @if ($savedFileExists)
                                    <small class="profile-proof-saved">Tersimpan: {{ basename($savedPath) }}. Unggah file baru hanya jika ingin menggantinya.</small>
                                @else
                                    <small class="profile-proof-hint">Unggah screenshot bukti follow akun ini.</small>
                                @endif
                                <input id="{{ $field }}" name="{{ $field }}" type="file" accept="image/jpeg,image/png,.jpg,.jpeg,.png" @required(!$savedFileExists)>
                                @error($field) <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="profile-completion-actions">
                    <p>Anda perlu melengkapi dan menyimpan profil ini sebelum dapat membuka dashboard atau mengirim pengajuan.</p>
                    <button class="submit-button" type="submit">{{ $isComplete ? 'Simpan Perubahan Profil' : 'Simpan Profil' }}</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
