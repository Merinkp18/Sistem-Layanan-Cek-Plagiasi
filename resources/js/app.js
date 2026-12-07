import './bootstrap';

const initializedSidebarShells = new Set();

document.querySelectorAll('[data-sidebar-toggle]').forEach((toggle) => {
	const targetId = toggle.getAttribute('aria-controls');
	const sidebar = targetId ? document.getElementById(targetId) : null;
	const shell = sidebar?.closest('.application-layout, .admin-shell');

	if (!(sidebar instanceof HTMLElement) || !(shell instanceof HTMLElement)) return;
	if (initializedSidebarShells.has(shell)) return;
	initializedSidebarShells.add(shell);

	const toggles = Array.from(shell.querySelectorAll('[data-sidebar-toggle]'));
	const isDashboard = shell.matches('.dashboard-layout');
	let isMobile = window.innerWidth <= 760;
	const setToggleState = (isExpanded, label) => {
		toggles.forEach((sidebarToggle) => {
			sidebarToggle.setAttribute('aria-expanded', String(isExpanded));
			sidebarToggle.setAttribute('aria-label', label);
		});
	};

	const closeSidebar = () => {
		shell.classList.remove('is-sidebar-open');
		document.body.classList.remove('has-open-sidebar');
		if (isDashboard && window.innerWidth > 760) {
			const isCollapsed = shell.classList.contains('is-sidebar-collapsed');
			setToggleState(!isCollapsed, isCollapsed ? 'Perlebar menu navigasi' : 'Ciutkan menu navigasi');
			return;
		}
		setToggleState(false, 'Buka menu navigasi');
	};

	if (isDashboard && window.innerWidth <= 760) {
		setToggleState(false, 'Buka menu navigasi');
	}

	toggles.forEach((sidebarToggle) => {
		sidebarToggle.addEventListener('click', () => {
			if (isDashboard && window.innerWidth > 760) {
				const isCollapsed = shell.classList.toggle('is-sidebar-collapsed');
				setToggleState(!isCollapsed, isCollapsed ? 'Perlebar menu navigasi' : 'Ciutkan menu navigasi');
				return;
			}

			const isOpen = !shell.classList.contains('is-sidebar-open');
			shell.classList.toggle('is-sidebar-open', isOpen);
			document.body.classList.toggle('has-open-sidebar', isOpen);
			setToggleState(isOpen, isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi');
		});
	});

	shell.addEventListener('click', (event) => {
		if (event.target === shell && shell.classList.contains('is-sidebar-open')) closeSidebar();
	});

	sidebar.addEventListener('click', (event) => {
		if (event.target instanceof Element && event.target.closest('a, button')) closeSidebar();
	});

	document.addEventListener('keydown', (event) => {
		if (event.key === 'Escape' && (!isDashboard || window.innerWidth <= 760)) closeSidebar();
	});

	window.addEventListener('resize', () => {
		if (isDashboard) {
			const nowMobile = window.innerWidth <= 760;
			if (nowMobile !== isMobile) {
				shell.classList.remove('is-sidebar-collapsed');
				closeSidebar();
				if (!nowMobile) {
					setToggleState(true, 'Ciutkan menu navigasi');
				}
				isMobile = nowMobile;
			}
			return;
		}

		if (window.innerWidth > 760) closeSidebar();
	});
});

document.querySelectorAll('.admin-submissions-filters').forEach((form) => {
	const search = form.querySelector('input[type="search"]');
	let searchTimeout;

	search?.addEventListener('input', () => {
		window.clearTimeout(searchTimeout);
		searchTimeout = window.setTimeout(() => form.requestSubmit(), 300);
	});

	form.querySelectorAll('select').forEach((select) => {
		select.addEventListener('change', () => {
			window.clearTimeout(searchTimeout);
			form.requestSubmit();
		});
	});
});

document.querySelectorAll('[data-admin-result-detail-open]').forEach((button) => {
	const target = button.dataset.adminResultDetailOpen;
	const modal = target ? document.getElementById(target) : null;

	if (!(modal instanceof HTMLDialogElement)) return;

	button.addEventListener('click', () => modal.showModal());
	modal.querySelectorAll('[data-admin-result-detail-close]').forEach((closeButton) => {
		closeButton.addEventListener('click', () => modal.close());
	});
	modal.addEventListener('click', (event) => {
		if (event.target === modal) modal.close();
	});
});

document.querySelectorAll('[data-admin-review-status]').forEach((select) => {
	const form = select.closest('form');
	const rejectionField = form?.querySelector('[data-rejection-field]');
	const rejectionNote = form?.querySelector('[data-rejection-note]');
	const resultCard = form?.querySelector('[data-result-card]');
	const resultField = form?.querySelector('[data-result-field]');
	const resultFile = form?.querySelector('[data-result-file]');
	const submitButton = document.querySelector('[data-review-submit-button]');
	const submitLabel = document.querySelector('[data-review-submit-label]');
	const submitCopy = document.querySelector('[data-review-submit-copy]');
	const submitHelp = document.querySelector('[data-review-submit-help]');

	if (!rejectionField || !rejectionNote || !resultCard || !resultField || !resultFile) return;

	const syncReviewAction = () => {
		const isRejected = select.value === 'ditolak';
		const isCompleted = select.value === 'selesai';
		rejectionField.hidden = !isRejected;
		rejectionNote.required = isRejected;
		resultCard.hidden = !isCompleted && resultCard.dataset.keepVisible !== 'true';
		resultField.hidden = !isCompleted;
		resultFile.required = isCompleted && select.dataset.resultExists !== 'true';

		if (submitButton instanceof HTMLButtonElement) {
			submitButton.disabled = !isRejected && !isCompleted;
		}
		if (submitLabel) {
			submitLabel.textContent = isRejected ? 'Tolak Pengajuan' : 'Simpan & Kirim Hasil';
		}
		if (submitCopy) {
			submitCopy.textContent = isRejected
				? 'Pastikan alasan penolakan sudah jelas.'
				: isCompleted
					? 'Unggah laporan hasil untuk menyelesaikan pengajuan.'
					: 'Pilih Selesai atau Ditolak setelah pemeriksaan.';
		}
		if (submitHelp) {
			submitHelp.textContent = isRejected
				? 'Alasan penolakan akan ditampilkan kepada pengaju.'
				: 'Status Selesai berlaku setelah laporan berhasil disimpan.';
		}
	};

	select.addEventListener('change', syncReviewAction);
	syncReviewAction();
});

const adminFileModal = document.querySelector('[data-admin-file-modal]');
if (adminFileModal instanceof HTMLDialogElement) {
	const title = adminFileModal.querySelector('[data-admin-file-title]');
	const image = adminFileModal.querySelector('[data-admin-file-image]');
	const pdf = adminFileModal.querySelector('[data-admin-file-pdf]');
	const fallback = adminFileModal.querySelector('[data-admin-file-fallback]');
	const openLink = adminFileModal.querySelector('[data-admin-file-open-link]');
	const downloadLink = adminFileModal.querySelector('[data-admin-file-download]');

	document.querySelectorAll('[data-admin-file-open]').forEach((button) => {
		button.addEventListener('click', () => {
			const url = button.dataset.fileUrl;
			const type = button.dataset.fileType;
			const extension = button.dataset.fileExtension?.toLowerCase();
			if (!url || !type || !title || !(image instanceof HTMLImageElement)
				|| !(pdf instanceof HTMLIFrameElement) || !fallback
				|| !(openLink instanceof HTMLAnchorElement) || !(downloadLink instanceof HTMLAnchorElement)) return;

			const canPreviewImage = type === 'image/jpeg' || type === 'image/png';
			const canPreviewPdf = type === 'application/pdf';
			const isWordDocument = type === 'application/msword'
				|| type === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
				|| extension === 'doc'
				|| extension === 'docx';
			title.textContent = button.dataset.fileLabel || 'Dokumen';
			image.hidden = !canPreviewImage;
			pdf.hidden = !canPreviewPdf;
			fallback.hidden = canPreviewImage || canPreviewPdf;
			fallback.textContent = isWordDocument
				? `Pratinjau ${extension === 'doc' ? 'DOC' : 'DOCX'} tidak tersedia karena browser tidak dapat menampilkan dokumen Word secara langsung. Buka atau unduh file untuk meninjaunya di Microsoft Word atau aplikasi yang kompatibel.`
				: 'Pratinjau langsung tidak tersedia untuk format file ini. Buka file di tab baru atau unduh dokumen asli.';
			image.removeAttribute('src');
			pdf.removeAttribute('src');
			if (canPreviewImage) image.src = url;
			if (canPreviewPdf) pdf.src = url;
			openLink.href = canPreviewImage || canPreviewPdf
				? url
				: url.replace(/\/preview$/, '/download');
			downloadLink.href = url.replace(/\/preview$/, '/download');
			adminFileModal.showModal();
		});
	});

	adminFileModal.querySelectorAll('[data-admin-file-close]').forEach((button) => {
		button.addEventListener('click', () => adminFileModal.close());
	});
	adminFileModal.addEventListener('click', (event) => {
		if (event.target === adminFileModal) adminFileModal.close();
	});
	adminFileModal.addEventListener('close', () => {
		image?.removeAttribute('src');
		pdf?.removeAttribute('src');
	});
}

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
	const input = document.getElementById(toggle.dataset.passwordToggle);

	if (!input) return;

	const hasEyeIcons = Boolean(
		toggle.querySelector('.eye-icon') && toggle.querySelector('.eye-off-icon')
	);
	if (hasEyeIcons) toggle.removeAttribute('title');

	const syncToggleVisibility = () => {
		const hasValue = input.value.length > 0;
		toggle.hidden = !hasValue;

		if (!hasValue && input.type === 'text') {
			input.type = 'password';
			toggle.setAttribute('aria-pressed', 'false');
			toggle.setAttribute('aria-label', 'Tampilkan password');
			if (!hasEyeIcons) {
				toggle.setAttribute('title', 'Tampilkan password');
				toggle.textContent = 'Lihat';
			}
		}
	};

	input.addEventListener('input', syncToggleVisibility);
	syncToggleVisibility();

	toggle.addEventListener('click', () => {
		const isVisible = input.type === 'text';

		input.type = isVisible ? 'password' : 'text';
		toggle.setAttribute('aria-pressed', String(!isVisible));
		toggle.setAttribute('aria-label', isVisible ? 'Tampilkan password' : 'Sembunyikan password');
		if (!hasEyeIcons) {
			toggle.setAttribute('title', isVisible ? 'Tampilkan password' : 'Sembunyikan password');
			toggle.textContent = isVisible ? 'Lihat' : 'Sembunyikan';
		}
	});
});

const staffRegistrationForm = document.getElementById('nip')?.closest('form');

if (staffRegistrationForm instanceof HTMLFormElement
	&& staffRegistrationForm.querySelector('[name="nama_lengkap"]')
	&& staffRegistrationForm.querySelector('[name="password_confirmation"]')) {
	const setLiveError = (input, errorId, message) => {
		const error = document.getElementById(errorId);
		input.setAttribute('aria-invalid', message ? 'true' : 'false');
		input.classList.toggle('is-invalid', Boolean(message));
		if (error) error.textContent = message;
	};

	const nameInput = staffRegistrationForm.querySelector('#nama_lengkap');
	const nipInput = staffRegistrationForm.querySelector('#nip');
	const emailInput = staffRegistrationForm.querySelector('#email');
	const phoneInput = staffRegistrationForm.querySelector('#no_hp');
	const passwordInput = staffRegistrationForm.querySelector('#password');
	const confirmationInput = staffRegistrationForm.querySelector('#password_confirmation');

	const validateName = () => {
		const value = nameInput.value.trim();
		let message = '';
		if (!value) message = 'Nama lengkap wajib diisi.';
		else if (!/^[\p{L}\p{M} .,’'\u2010\u2011-]+$/u.test(value)) {
			message = 'Nama hanya boleh berisi huruf, spasi, titik, koma, apostrof, dan tanda strip.';
		}
		setLiveError(nameInput, 'nama_lengkap_error', message);
	};

	const validateNip = () => {
		const value = nipInput.value;
		let message = '';
		if (!value) message = 'NIP wajib diisi.';
		else if (!/^\d+$/.test(value)) message = 'NIP hanya boleh berisi angka.';
		else if (value.length !== 18) message = 'NIP harus terdiri dari 18 digit angka.';
		setLiveError(nipInput, 'nip_error', message);
	};

	const validateEmail = () => {
		const value = emailInput.value.trim();
		let message = '';
		if (!value) message = 'Email wajib diisi.';
		else if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/u.test(value)) message = 'Format alamat email tidak valid.';
		setLiveError(emailInput, 'email_error', message);
	};

	const validatePhone = () => {
		const value = phoneInput.value;
		let message = '';
		if (!value) message = 'Nomor HP wajib diisi.';
		else if (!/^\d+$/.test(value)) message = 'Nomor HP hanya boleh berisi angka.';
		else if (!/^628\d{8,12}$/.test(value)) message = 'Nomor HP tidak valid (contoh: 62XXXXXXXXXXX).';
		setLiveError(phoneInput, 'no_hp_error', message);
	};

	const validatePassword = () => {
		const value = passwordInput.value;
		let message = '';
		if (!value) message = 'Password wajib diisi.';
		else if (value.length < 8) message = 'Password minimal 8 karakter.';
		else if (!/[A-Za-z]/.test(value) || !/\d/.test(value)) {
			message = 'Password harus mengandung huruf dan angka.';
		}
		setLiveError(passwordInput, 'password_error', message);
		validateConfirmation();
	};

	const validateConfirmation = () => {
		const value = confirmationInput.value;
		let message = '';
		if (!value) message = 'Konfirmasi password wajib diisi.';
		else if (value !== passwordInput.value) message = 'Konfirmasi password tidak sama.';
		setLiveError(confirmationInput, 'password_confirmation_error', message);
	};

	nameInput.addEventListener('input', validateName);
	nipInput.addEventListener('input', validateNip);
	emailInput.addEventListener('input', validateEmail);
	phoneInput.addEventListener('input', validatePhone);
	passwordInput.addEventListener('input', validatePassword);
	confirmationInput.addEventListener('input', validateConfirmation);

	nameInput.addEventListener('blur', validateName);
	nipInput.addEventListener('blur', validateNip);
	emailInput.addEventListener('blur', validateEmail);
	phoneInput.addEventListener('blur', validatePhone);
	passwordInput.addEventListener('blur', validatePassword);
	confirmationInput.addEventListener('blur', validateConfirmation);

	staffRegistrationForm.addEventListener('submit', (event) => {
		validateName();
		validateNip();
		validateEmail();
		validatePhone();
		validatePassword();
		validateConfirmation();

		if (staffRegistrationForm.querySelector('[aria-invalid="true"]')) {
			event.preventDefault();
			staffRegistrationForm.querySelector('[aria-invalid="true"]')?.focus();
		}
	});
}

document.querySelectorAll('[data-email-template-open]').forEach((button) => {
	const modalId = button.dataset.emailTemplateOpen;
	const modal = modalId ? document.getElementById(modalId) : null;

	if (!(modal instanceof HTMLDialogElement)) return;

	button.addEventListener('click', () => modal.showModal());
	modal.querySelectorAll('[data-email-template-close]').forEach((closeButton) => {
		closeButton.addEventListener('click', () => modal.close());
	});
	modal.addEventListener('click', (event) => {
		if (event.target === modal) modal.close();
	});

	if (modal.hasAttribute('open')) {
		modal.removeAttribute('open');
		modal.showModal();
	}
});

const submissionModal = document.querySelector('[data-dashboard-modal]');
if (submissionModal instanceof HTMLDialogElement) {
	const submissionTypeOptions = submissionModal.querySelectorAll('input[name="jenis_pengajuan"]');
	const skField = submissionModal.querySelector('[data-sk-field]');
	const skInput = skField?.querySelector('input[type="file"]');

	const syncSubmissionType = () => {
		const selectedType = submissionModal.querySelector('input[name="jenis_pengajuan"]:checked')?.value;
		const requiresSk = selectedType === 'skripsi';

		submissionTypeOptions.forEach((option) => {
			option.closest('[data-submission-type-card]')?.classList.toggle('is-selected', option.checked);
		});

		if (skField instanceof HTMLElement && skInput instanceof HTMLInputElement) {
			skField.hidden = !requiresSk;
			skInput.disabled = !requiresSk;
			skInput.required = requiresSk;

			if (!requiresSk) skInput.value = '';
		}
	};

	submissionTypeOptions.forEach((option) => {
		option.addEventListener('change', syncSubmissionType);
	});
	syncSubmissionType();

	document.querySelectorAll('[data-dashboard-modal-open]').forEach((button) => {
		button.addEventListener('click', () => submissionModal.showModal());
	});

	document.querySelectorAll('[data-dashboard-modal-close]').forEach((button) => {
		button.addEventListener('click', () => submissionModal.close());
	});

	if (submissionModal.hasAttribute('open')) {
		submissionModal.removeAttribute('open');
		submissionModal.showModal();
	}

	submissionModal.addEventListener('click', (event) => {
		if (event.target === submissionModal) submissionModal.close();
	});
}

document.querySelectorAll('[data-submission-detail-modal]').forEach((modal) => {
	if (!(modal instanceof HTMLDialogElement)) return;

	document.querySelectorAll('[data-submission-detail-open]').forEach((button) => {
		if (button.dataset.submissionDetailOpen === modal.id) {
			button.addEventListener('click', () => modal.showModal());
		}
	});
	modal.querySelectorAll('[data-submission-detail-close]').forEach((closeButton) => {
		closeButton.addEventListener('click', () => modal.close());
	});
	modal.addEventListener('click', (event) => {
		if (event.target === modal) modal.close();
	});
	if (modal.hasAttribute('open')) {
		modal.removeAttribute('open');
		modal.showModal();
	}
});

document.querySelectorAll('[data-result-repair-modal]').forEach((modal) => {
	if (!(modal instanceof HTMLDialogElement)) return;

	document.querySelectorAll(`[data-result-repair-open="${modal.id}"]`).forEach((button) => {
		button.addEventListener('click', () => modal.showModal());
	});
	modal.querySelectorAll('[data-result-repair-close]').forEach((button) => {
		button.addEventListener('click', () => modal.close());
	});
	modal.addEventListener('click', (event) => {
		if (event.target === modal) modal.close();
	});
	if (modal.hasAttribute('open')) {
		modal.removeAttribute('open');
		modal.showModal();
	}
});

const profileProofModal = document.querySelector('[data-profile-proof-modal]');
if (profileProofModal instanceof HTMLDialogElement) {
	const title = profileProofModal.querySelector('[data-profile-proof-title]');
	const image = profileProofModal.querySelector('[data-profile-proof-image]');
	const pdf = profileProofModal.querySelector('[data-profile-proof-pdf]');
	const openLink = profileProofModal.querySelector('[data-profile-proof-open-link]');
	const downloadLink = profileProofModal.querySelector('[data-profile-proof-download]');

	document.querySelectorAll('[data-profile-proof-open]').forEach((button) => {
		button.addEventListener('click', () => {
			const url = button.dataset.proofUrl;
			const type = button.dataset.proofType;
			if (!url || !type || !title || !(image instanceof HTMLImageElement) || !(pdf instanceof HTMLIFrameElement)
				|| !(openLink instanceof HTMLAnchorElement) || !(downloadLink instanceof HTMLAnchorElement)) return;

			title.textContent = button.dataset.proofLabel || 'Bukti akun resmi';
			image.hidden = type !== 'image/jpeg' && type !== 'image/png';
			pdf.hidden = type !== 'application/pdf';
			image.removeAttribute('src');
			pdf.removeAttribute('src');
			if (type === 'image/jpeg' || type === 'image/png') image.src = url;
			if (type === 'application/pdf') pdf.src = url;
			openLink.href = url;
			downloadLink.href = `${url.replace(/\/preview$/, '')}/download`;
			profileProofModal.showModal();
		});
	});

	profileProofModal.querySelectorAll('[data-profile-proof-close]').forEach((button) => {
		button.addEventListener('click', () => profileProofModal.close());
	});
	profileProofModal.addEventListener('click', (event) => {
		if (event.target === profileProofModal) profileProofModal.close();
	});
	profileProofModal.addEventListener('close', () => {
		image?.removeAttribute('src');
		pdf?.removeAttribute('src');
	});
}

document.querySelectorAll('[data-submission-wizard]').forEach((form) => {
	const panels = [...form.querySelectorAll('[data-wizard-panel]')];
	const indicators = [...document.querySelectorAll('[data-step-indicator]')];
	const purposeSelect = form.querySelector('[data-purpose-select]');
	const skInput = form.querySelector('[data-sk-input]');
	let currentStep = Number(form.dataset.initialStep || 1);
	form.noValidate = true;

	const showStep = (step) => {
		currentStep = step;
		panels.forEach((panel) => {
			const isActive = Number(panel.dataset.wizardPanel) === step;
			panel.hidden = !isActive;
			panel.classList.toggle('is-active', isActive);
		});
		indicators.forEach((indicator) => {
			const indicatorStep = Number(indicator.dataset.stepIndicator);
			indicator.classList.toggle('is-current', indicatorStep === step);
			indicator.classList.toggle('is-done', indicatorStep < step);
		});
	};

	const syncSkRequirement = () => {
		if (!purposeSelect || !skInput) return;

		const isThesis = purposeSelect.value === 'Skripsi';
		skInput.required = isThesis;
	};

	form.querySelectorAll('[data-wizard-next]').forEach((button) => {
		button.addEventListener('click', () => {
			const currentPanel = panels.find((panel) => Number(panel.dataset.wizardPanel) === currentStep);
			const fields = [...currentPanel.querySelectorAll('input, select, textarea')];
			const invalidField = fields.find((field) => !field.checkValidity());

			if (invalidField) {
				invalidField.reportValidity();
				return;
			}

			showStep(Math.min(currentStep + 1, panels.length));
		});
	});

	form.querySelectorAll('[data-wizard-back]').forEach((button) => {
		button.addEventListener('click', () => showStep(Math.max(currentStep - 1, 1)));
	});

	form.addEventListener('submit', (event) => {
		for (const panel of panels) {
			const invalidField = [...panel.querySelectorAll('input, select, textarea')]
				.find((field) => !field.checkValidity());

			if (invalidField) {
				event.preventDefault();
				showStep(Number(panel.dataset.wizardPanel));
				invalidField.reportValidity();
				return;
			}
		}
	});

	purposeSelect?.addEventListener('change', syncSkRequirement);
	syncSkRequirement();

	showStep(currentStep);
});

document.querySelectorAll('[data-file-dropzone]').forEach((dropzone) => {
	const input = dropzone.querySelector('input[type="file"]');
	const fileName = dropzone.querySelector('[data-selected-file]');

	if (!input || !fileName) return;

	const showSelectedFile = () => {
		const selectedFile = input.files[0];
		fileName.textContent = selectedFile?.name || 'Belum ada file dipilih';
		fileName.title = selectedFile?.name || '';
		dropzone.classList.toggle('has-file', input.files.length > 0);
	};

	input.addEventListener('change', showSelectedFile);
	['dragenter', 'dragover'].forEach((eventName) => {
		dropzone.addEventListener(eventName, (event) => {
			event.preventDefault();
			dropzone.classList.add('is-dragging');
		});
	});

	['dragleave', 'drop'].forEach((eventName) => {
		dropzone.addEventListener(eventName, (event) => {
			event.preventDefault();
			dropzone.classList.remove('is-dragging');
		});
	});

	dropzone.addEventListener('drop', (event) => {
		if (!event.dataTransfer?.files.length) return;

		input.files = event.dataTransfer.files;
		input.dispatchEvent(new Event('change', { bubbles: true }));
	});
});
