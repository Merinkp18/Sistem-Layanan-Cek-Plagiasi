<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Profil Saya | SILACEK</title>
    @vite(['resources/css/app.css'])
</head>
<body class="application-page dashboard-page">
    <div class="application-layout dashboard-layout">
        <x-applicant-sidebar active="profile" />

        <main class="application-main dashboard-main profile-main">
            <header class="application-header dashboard-header">
                <button class="mobile-sidebar-toggle dashboard-mobile-toggle" type="button" aria-controls="application-sidebar" aria-expanded="false" aria-label="Buka menu navigasi" data-sidebar-toggle>
                    <span class="mobile-sidebar-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span>
                </button>
                <div class="dashboard-header-copy">
                    <h1>Profil Saya</h1>
                </div>
                @include('components.applicant-user-menu')
            </header>

            @if (session('profile_updated'))
                <div class="profile-notice" role="status">{{ session('profile_updated') }}</div>
            @endif
            @if ($errors->any())
                <div class="submission-alert" role="alert">
                    <strong>Periksa kembali data berikut:</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="profile-card profile-account-card">
                <div class="profile-card-heading">
                    <span class="profile-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="8" r="3.2"/><path d="M5 20c.4-3.6 2.8-5.5 7-5.5s6.6 1.9 7 5.5H5Z"/></svg></span>
                    <div>
                        <h2>Informasi Akun</h2>
                        <p>{{ $isPortalProfile ? 'Identitas Portal tetap; data diri dan bukti akun dapat diperbarui.' : 'Perbarui nama, email, nomor handphone, dan unit.' }}</p>
                    </div>
                </div>

                @if ($isPortalProfile && $isEditing)
                    <form method="POST" action="{{ route('applicant-profile.complete.store') }}" class="profile-form" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="return_to_profile" value="1">
                        <div class="profile-fields">
                            @if (session('actor_role') === 'dosen')
                                <div class="profile-field">
                                    <label for="nama_lengkap">Nama Lengkap</label>
                                    <input id="nama_lengkap" name="nama_lengkap" type="text" value="{{ old('nama_lengkap', $applicantProfile->nama_lengkap ?? session('actor_name')) }}" maxlength="100" autocomplete="name" required>
                                    @error('nama_lengkap') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="profile-field">
                                    <label for="nim_nip">NIP</label>
                                    <input id="nim_nip" type="text" value="{{ session('actor_nim_nip') }}" readonly>
                                </div>
                                <div class="profile-field">
                                    <label for="email">Email</label>
                                    <input id="email" name="email" type="email" value="{{ old('email', $applicantProfile->email ?? '') }}" maxlength="100" autocomplete="email" required>
                                    @error('email') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="profile-field">
                                    <label for="no_hp">Nomor Handphone (WhatsApp)</label>
                                    <input id="no_hp" name="no_hp" type="tel" value="{{ old('no_hp', $applicantProfile->no_hp ?? '') }}" maxlength="20" autocomplete="tel" required>
                                    @error('no_hp') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="profile-field">
                                    <label for="unit">Institusi</label>
                                    <input id="unit" type="text" value="{{ \App\Services\ApplicantProfileService::DOSEN_INSTITUTION }}" readonly>
                                </div>
                                <div class="profile-field">
                                    <label for="jenis_pengaju">Jenis Pengaju</label>
                                    <input id="jenis_pengaju" type="text" value="Dosen" readonly>
                                </div>
                            @else
                                <div class="profile-field">
                                    <label for="nama_lengkap">Nama Lengkap</label>
                                    <input id="nama_lengkap" type="text" value="{{ session('actor_name') }}" readonly>
                                </div>
                                <div class="profile-field">
                                    <label for="nim_nip">NIM / NIP</label>
                                    <input id="nim_nip" type="text" value="{{ session('actor_nim_nip') }}" readonly>
                                </div>
                                <div class="profile-field">
                                    <label for="jenis_pengguna">Jenis Pengguna</label>
                                    <input id="jenis_pengguna" type="text" value="Mahasiswa" readonly>
                                </div>
                                <div class="profile-field">
                                    <label for="email">Email</label>
                                    <input id="email" name="email" type="email" value="{{ old('email', $applicantProfile->email ?? '') }}" maxlength="100" autocomplete="email" required>
                                    @error('email') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="profile-field">
                                    <label for="no_hp">Nomor Handphone</label>
                                    <input id="no_hp" name="no_hp" type="tel" value="{{ old('no_hp', $applicantProfile->no_hp ?? '') }}" maxlength="20" autocomplete="tel" required>
                                    @error('no_hp') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                                <div class="profile-field">
                                    <label for="jurusan">Program Studi / Unit</label>
                                    <input id="jurusan" name="jurusan" type="text" value="{{ old('jurusan', $applicantProfile->jurusan ?? '') }}" maxlength="100" required>
                                    @error('jurusan') <span class="field-error">{{ $message }}</span> @enderror
                                </div>
                            @endif
                        </div>

                        <section class="profile-proof-section profile-proof-edit-section" aria-labelledby="profile-proof-heading">
                            <div class="profile-proof-heading">
                                <div>
                                    <h3 id="profile-proof-heading">Bukti Mengikuti Akun Resmi</h3>
                                    <p>Pilih berkas baru hanya untuk mengganti bukti yang tersimpan.</p>
                                </div>
                            </div>
                            <div class="profile-social-grid">
                                @foreach ([
                                    'ss_ig_perpus' => ['label' => 'Instagram Perpustakaan', 'account' => $socialAccounts['instagram_library'] ?? ''],
                                    'ss_ig_cinta_pustaka' => ['label' => 'Instagram Cinta Pustaka', 'account' => $socialAccounts['instagram_cinta_pustaka'] ?? ''],
                                    'ss_tiktok_cinta_pustaka' => ['label' => 'TikTok Cinta Pustaka', 'account' => $socialAccounts['tiktok_cinta_pustaka'] ?? ''],
                                ] as $field => $item)
                                    @php
                                        $savedPath = $applicantProfile->{$field} ?? null;
                                        $savedFileExists = is_string($savedPath) && \Illuminate\Support\Facades\Storage::disk('local')->exists($savedPath);
                                    @endphp
                                    <div class="profile-social-item">
                                        <label for="{{ $field }}">{{ $item['label'] }} <span>*</span></label>
                                        @if ($item['account'] !== '')
                                            <a href="{{ $item['account'] }}" target="_blank" rel="noopener noreferrer">{{ parse_url($item['account'], PHP_URL_HOST) }}{{ parse_url($item['account'], PHP_URL_PATH) }}</a>
                                        @endif
                                        <small>{{ $savedFileExists ? 'Tersimpan: '.basename($savedPath).'. Unggah file baru jika ingin menggantinya.' : 'Bukti belum tersedia; berkas wajib diunggah.' }}</small>
                                        <input id="{{ $field }}" name="{{ $field }}" type="file" accept="image/jpeg,image/png,.jpg,.jpeg,.png" @required(!$savedFileExists)>
                                        @error($field) <span class="field-error">{{ $message }}</span> @enderror
                                    </div>
                                @endforeach
                            </div>
                        </section>

                        <div class="profile-actions profile-inline-edit-actions">
                            <a class="secondary-button" href="{{ route('profile.edit') }}">Batal</a>
                            <button class="submit-button" type="submit">Simpan Perubahan</button>
                        </div>
                    </form>
                @elseif ($isPortalProfile && session('actor_role') === 'dosen')
                    <div class="profile-fields">
                        <div class="profile-field">
                            <label for="nama_lengkap">Nama Lengkap</label>
                            <input id="nama_lengkap" type="text" value="{{ $applicantProfile->nama_lengkap ?? session('actor_name') }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="nim_nip">NIP</label>
                            <input id="nim_nip" type="text" value="{{ session('actor_nim_nip') }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="email_akun">Email</label>
                            <input id="email_akun" type="email" value="{{ $applicantProfile->email ?? '' }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="no_hp_akun">Nomor Handphone (WhatsApp)</label>
                            <input id="no_hp_akun" type="tel" value="{{ $applicantProfile->no_hp ?? '' }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="unit">Institusi</label>
                            <input id="unit" type="text" value="{{ \App\Services\ApplicantProfileService::DOSEN_INSTITUTION }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="jenis_pengaju">Jenis Pengaju</label>
                            <input id="jenis_pengaju" type="text" value="Dosen" readonly>
                        </div>
                    </div>
                @elseif ($isPortalProfile)
                    <div class="profile-fields">
                        <div class="profile-field">
                            <label for="nama_lengkap">Nama Lengkap</label>
                            <input id="nama_lengkap" type="text" value="{{ session('actor_name') }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="nim_nip">NIM / NIP</label>
                            <input id="nim_nip" type="text" value="{{ session('actor_nim_nip') }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="jenis_pengguna">Jenis Pengguna</label>
                            <input id="jenis_pengguna" type="text" value="{{ session('actor_role') === 'dosen' ? 'Dosen' : 'Mahasiswa' }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="email_akun">Email</label>
                            <input id="email_akun" type="email" value="{{ $applicantProfile->email ?? '' }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="no_hp_akun">Nomor Handphone</label>
                            <input id="no_hp_akun" type="tel" value="{{ $applicantProfile->no_hp ?? '' }}" readonly>
                        </div>
                        <div class="profile-field">
                            <label for="jurusan">Program Studi / Unit</label>
                            <input id="jurusan" type="text" value="{{ $applicantProfile->jurusan ?? session('actor_jurusan') }}" readonly>
                        </div>
                    </div>
                @else
                    <form method="POST" action="{{ route('profile.update') }}" class="profile-form">
                        @csrf
                        @method('PUT')
                        <div class="profile-fields">
                            <div class="profile-field">
                                <label for="nama_lengkap">Nama Lengkap</label>
                                <input id="nama_lengkap" name="nama_lengkap" type="text" value="{{ old('nama_lengkap', $profile->nama_lengkap) }}" maxlength="100" autocomplete="name" required>
                                @error('nama_lengkap') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="profile-field">
                                <label for="nip">NIP (tidak dapat diubah)</label>
                                <input id="nip" type="text" value="{{ $profile->nip }}" readonly>
                            </div>
                            <div class="profile-field">
                                <label for="email">Email</label>
                                <input id="email" name="email" type="email" value="{{ old('email', $profile->email) }}" maxlength="100" autocomplete="email" required>
                                @error('email') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="profile-field">
                                <label for="no_hp">Nomor Handphone (WhatsApp)</label>
                                <input id="no_hp" name="no_hp" type="tel" value="{{ old('no_hp', $profile->no_hp) }}" placeholder="Contoh: 6281234567890" maxlength="15" autocomplete="tel" required>
                                @error('no_hp') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="profile-field">
                                <label for="jurusan">Unit</label>
                                <input id="jurusan" name="jurusan" type="text" value="{{ old('jurusan', $applicantProfile->jurusan ?? '') }}" maxlength="100" required>
                                @error('jurusan') <span class="field-error">{{ $message }}</span> @enderror
                            </div>
                            <div class="profile-field">
                                <label for="jenis_pengaju">Jenis Pengaju</label>
                                <input id="jenis_pengaju" type="text" value="Pegawai" readonly>
                            </div>
                        </div>
                        <div class="profile-actions">
                            <button class="submit-button" type="submit">Simpan Perubahan</button>
                        </div>
                    </form>
                @endif
                @if (($profileProofs || $isPortalProfile) && ! ($isPortalProfile && $isEditing))
                    <section class="profile-proof-section" aria-labelledby="profile-proof-heading">
                        <div class="profile-proof-heading">
                            <div>
                                <h3 id="profile-proof-heading">Bukti Mengikuti Akun Resmi</h3>
                                <p>Bukti yang tersimpan pada profil Anda.</p>
                            </div>
                            <span>{{ count($profileProofs) }} file</span>
                        </div>
                        @if ($profileProofs)
                            <ul class="profile-proof-list">
                                @foreach ($profileProofs as $proof)
                                    @php($canPreviewProof = in_array($proof['mime_type'], ['image/jpeg', 'image/png', 'application/pdf'], true))
                                    <li class="profile-proof-item">
                                        <span class="profile-proof-icon {{ $proof['mime_type'] === 'application/pdf' ? 'is-pdf' : 'is-image' }}" aria-hidden="true">
                                            @if ($proof['mime_type'] === 'application/pdf')
                                                <svg viewBox="0 0 24 24" fill="none"><path d="M6 2.75h8l4.5 4.5v14H6z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M14 3v5h5M8.5 15h7M8.5 18h5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                                            @else
                                                <svg viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="18" height="18" rx="3" stroke="currentColor" stroke-width="1.6"/><circle cx="8.5" cy="8.5" r="1.7" fill="currentColor"/><path d="m4.5 18 5-5 3.2 3.2 2.3-2.3 4.5 4.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            @endif
                                        </span>
                                        <div class="profile-proof-copy">
                                            <strong>{{ $proof['label'] }}</strong>
                                            <span>{{ $proof['extension'] }} · File tersimpan</span>
                                        </div>
                                        <div class="profile-proof-actions">
                                            @if ($canPreviewProof)
                                                <button class="profile-proof-view" type="button"
                                                    data-profile-proof-open
                                                    data-proof-url="{{ route('profile.proof', ['proof' => $proof['field']]) }}"
                                                    data-proof-type="{{ $proof['mime_type'] }}"
                                                    data-proof-label="{{ $proof['label'] }}">
                                                    Lihat Bukti
                                                </button>
                                            @else
                                                <span class="profile-proof-unavailable">Preview tidak tersedia</span>
                                            @endif
                                            <a href="{{ route('profile.proof', ['proof' => $proof['field'], 'mode' => 'preview']) }}" target="_blank" rel="noopener">Buka</a>
                                            <a href="{{ route('profile.proof', ['proof' => $proof['field'], 'mode' => 'download']) }}">Unduh</a>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="profile-proof-empty">Belum ada bukti yang tersimpan.</p>
                        @endif
                    </section>
                    <div class="profile-footer-actions">
                        <p>Perlu memperbarui informasi atau bukti yang tersimpan?</p>
                        <a class="secondary-button" href="{{ $isPortalProfile ? route('profile.edit', ['edit' => 1]) : route('applicant-profile.complete') }}">Perbarui Data Profil atau Bukti</a>
                    </div>
                @endif
            </section>

            <dialog class="profile-proof-modal" data-profile-proof-modal aria-labelledby="profile-proof-modal-title">
                <header class="profile-proof-modal-header">
                    <div>
                        <span class="eyebrow">Pratinjau dokumen</span>
                        <h2 id="profile-proof-modal-title" data-profile-proof-title>Bukti akun resmi</h2>
                    </div>
                    <button class="profile-proof-modal-close" type="button" aria-label="Tutup pratinjau" data-profile-proof-close>&times;</button>
                </header>
                <div class="profile-proof-modal-content">
                    <img data-profile-proof-image alt="" hidden>
                    <iframe data-profile-proof-pdf title="Pratinjau bukti PDF" hidden></iframe>
                </div>
                <footer class="profile-proof-modal-footer">
                    <a data-profile-proof-open-link target="_blank" rel="noopener">Buka di tab baru</a>
                    <a class="submit-button" data-profile-proof-download>Unduh Bukti</a>
                </footer>
            </dialog>
        </main>
    </div>
    @vite(['resources/js/app.js'])
</body>
</html>