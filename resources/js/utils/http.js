/**
 * POST JSON ke panel di luar Inertia, untuk respons yang tidak boleh masuk riwayat browser (props
 * Inertia tersimpan di history.state), mis. kode aktivasi. Melempar Error dengan pesan siap tampil.
 */
export async function postPanel(url, data = {}) {
    const token = document.cookie
        .split('; ')
        .find((c) => c.startsWith('XSRF-TOKEN-PANEL='))
        ?.split('=')[1];

    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
            body: JSON.stringify(data),
        });
    } catch {
        throw new Error('Tidak bisa menghubungi server. Periksa koneksi lalu coba lagi.');
    }

    if (response.ok) return response;

    const isi = await response.json().catch(() => ({}));
    const pesan = {
        401: 'Sesi telah berakhir. Muat ulang halaman lalu login lagi.',
        419: 'Sesi telah berakhir. Muat ulang halaman lalu coba lagi.',
        429: 'Terlalu sering. Tunggu sebentar lalu coba lagi.',
    };

    throw new Error(
        pesan[response.status] ??
            (response.status === 422 || response.status === 403 ? isi.message : null) ??
            'Terjadi kesalahan di server. Coba lagi.',
    );
}
