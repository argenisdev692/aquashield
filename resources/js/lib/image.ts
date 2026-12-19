/**
 * Shrinks a phone photo before it is uploaded: less to send over a job-site
 * connection, and less for the server to decode. The server validates and
 * re-encodes whatever arrives, so this is never a security step.
 */

const MAX_EDGE = 2048;

const QUALITY = 0.85;

/** The photo at most `MAX_EDGE` wide or tall, or the file as it came. */
export async function shrinkPhoto(file: File): Promise<File> {
    if (typeof createImageBitmap !== 'function') {
        return file;
    }

    let bitmap: ImageBitmap;

    try {
        // Applies the EXIF rotation, which a canvas copy would otherwise lose.
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
        // Not something this browser can decode: the server says what is wrong.
        return file;
    }

    try {
        const scale = MAX_EDGE / Math.max(bitmap.width, bitmap.height);

        if (scale >= 1) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        const context = canvas.getContext('2d');

        if (context === null) {
            return file;
        }

        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise<Blob | null>((resolve) => {
            canvas.toBlob(resolve, 'image/jpeg', QUALITY);
        });

        return blob === null
            ? file
            : new File([blob], `${file.name.replace(/\.[^.]+$/, '')}.jpg`, { type: 'image/jpeg' });
    } finally {
        bitmap.close();
    }
}
