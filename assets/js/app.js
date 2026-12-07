document.querySelectorAll('[data-modal]').forEach((button) => button.addEventListener('click', () => document.getElementById(button.dataset.modal)?.classList.add('open')));
document.querySelectorAll('[data-close]').forEach((button) => button.addEventListener('click', () => button.closest('.modal')?.classList.remove('open')));
document.querySelectorAll('.modal').forEach((modal) => modal.addEventListener('click', (event) => { if (event.target === modal) modal.classList.remove('open'); }));
document.querySelector('[data-menu]')?.addEventListener('click', () => {
    document.querySelector('.top-nav')?.classList.toggle('mobile-open');
    document.querySelector('.sidebar')?.classList.toggle('open');
});

// Maskot dashboard: mulai setelah layout selesai supaya gerakan selalu terlihat.
const mascot = document.querySelector('.hero-mascot');
if (mascot) {
    mascot.classList.add('mascot-live');

    // Gerakan utama memakai requestAnimationFrame supaya tetap terlihat
    // meskipun CSS animation dinonaktifkan oleh browser/perangkat.
    const moveMascot = (time) => {
        const hop = -Math.abs(Math.sin(time / 430)) * 24;
        const tilt = Math.sin(time / 520) * 3;
        mascot.style.setProperty('--bunny-y', `${hop.toFixed(2)}px`);
        mascot.style.setProperty('--bunny-tilt', `${tilt.toFixed(2)}deg`);
        requestAnimationFrame(moveMascot);
    };
    requestAnimationFrame(moveMascot);

    mascot.addEventListener('click', () => {
        mascot.classList.add('mascot-live');
    });
}

if (new URLSearchParams(window.location.search).get('page') === 'barang') {
    document.querySelector('#inventaris')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Pencarian barang melalui kamera: memakai BarcodeDetector bawaan browser.
const openScanner = document.querySelector('#openScanner');
const scannerBox = document.querySelector('#scannerBox');
const scannerVideo = document.querySelector('#scannerVideo');
const scannerMessage = document.querySelector('#scannerMessage');
let scannerStream = null;
let scannerLoop = null;

function closeScanner() {
    if (scannerLoop) cancelAnimationFrame(scannerLoop);
    scannerStream?.getTracks().forEach((track) => track.stop());
    scannerStream = null;
    if (scannerBox) scannerBox.hidden = true;
}

document.querySelector('#closeScanner')?.addEventListener('click', closeScanner);
openScanner?.addEventListener('click', async () => {
    if (!scannerBox || !scannerVideo) return;
    scannerBox.hidden = false;
    if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia) {
        if (scannerMessage) scannerMessage.textContent = 'Browser belum mendukung scan kamera. Ketik kode barang pada kolom pencarian.';
        return;
    }
    try {
        scannerStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
        scannerVideo.srcObject = scannerStream;
        const detector = new BarcodeDetector({ formats: ['code_128', 'code_39', 'ean_13', 'ean_8', 'qr_code'] });
        const searchInput = document.querySelector('.inv-search-input');
        const scan = async () => {
            if (scannerBox.hidden) return;
            try {
                const codes = await detector.detect(scannerVideo);
                if (codes.length && searchInput) {
                    searchInput.value = codes[0].rawValue;
                    closeScanner();
                    searchInput.form?.submit();
                    return;
                }
            } catch (error) { /* kamera belum siap, lanjutkan pemindaian */ }
            scannerLoop = requestAnimationFrame(scan);
        };
        scannerVideo.addEventListener('loadeddata', scan, { once: true });
    } catch (error) {
        if (scannerMessage) scannerMessage.textContent = 'Kamera tidak dapat diakses. Pastikan izin kamera sudah diberikan.';
    }
});

// RFID reader USB/Bluetooth yang bertindak seperti keyboard akan otomatis
// mengisi pencarian setelah UID diakhiri tombol Enter.
const rfidInput = document.querySelector('#rfidSearchInput');
let rfidBuffer = '';
let rfidTimer = null;
document.querySelector('#focusRfid')?.addEventListener('click', () => {
    rfidInput?.focus();
    if (rfidInput) rfidInput.select();
    const message = document.querySelector('#scannerMessage');
    if (message) message.textContent = 'RFID aktif. Tempelkan kartu/tag ke reader lalu tunggu bunyi bip.';
});
document.addEventListener('keydown', (event) => {
    if (!rfidInput || !document.querySelector('.inv-page')) return;
    if (event.key === 'Enter' && rfidBuffer.length >= 3) {
        event.preventDefault();
        rfidInput.value = rfidBuffer;
        rfidBuffer = '';
        rfidInput.form?.submit();
        return;
    }
    if (event.key.length !== 1 || event.ctrlKey || event.altKey || event.metaKey) return;
    if (event.target.matches('input, textarea, select')) return;
    rfidBuffer += event.key;
    clearTimeout(rfidTimer);
    rfidTimer = setTimeout(() => { rfidBuffer = ''; }, 180);
});
