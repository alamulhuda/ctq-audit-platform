/**
 * Perkecil foto dari kamera HP sebelum diunggah.
 *
 * Foto kamera bisa 3–6 MB. Jaringan pabrik tidak selalu kuat, jadi resize ke
 * sisi terpanjang 1280 px dan JPEG kualitas 0.7. Kalau gagal (browser lama),
 * kembalikan file asli supaya input tetap bisa disubmit.
 */
export async function compressImage(file, maxSize = 1280, quality = 0.7) {
    if (!file || !file.type?.startsWith('image/')) {
        return file;
    }

    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, maxSize / Math.max(bitmap.width, bitmap.height));
        const width = Math.round(bitmap.width * scale);
        const height = Math.round(bitmap.height * scale);

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;

        const context = canvas.getContext('2d');

        if (!context) {
            return file;
        }

        context.drawImage(bitmap, 0, 0, width, height);
        bitmap.close?.();

        const blob = await new Promise((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', quality),
        );

        if (!blob) {
            return file;
        }

        return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', {
            type: 'image/jpeg',
            lastModified: Date.now(),
        });
    } catch {
        return file;
    }
}
