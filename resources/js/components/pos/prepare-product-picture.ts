export type PictureUpload = { maxBytes: number; maxDimension: number };

export async function prepareProductPicture(
    file: File,
    { maxBytes, maxDimension }: PictureUpload,
): Promise<File> {
    if (maxBytes <= 0) {
        throw new Error('Picture uploads are disabled on this server.');
    }

    if (
        file.type
            ? !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)
            : !/\.(jpe?g|png|webp)$/i.test(file.name)
    ) {
        throw new Error('Choose a JPEG, PNG, or WebP picture.');
    }

    if (file.size > 25 * 1024 * 1024) {
        throw new Error('This picture is over 25 MB. Choose a smaller copy.');
    }

    const image = new Image();
    const source = URL.createObjectURL(file);

    try {
        image.src = source;
        await image.decode().catch(() => {
            throw new Error(
                'This picture could not be opened. Try another file.',
            );
        });

        const longestSide = Math.max(image.naturalWidth, image.naturalHeight);
        if (file.size <= maxBytes && longestSide <= maxDimension) {
            return file;
        }

        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');
        if (!context) {
            throw new Error(
                'This browser could not resize the picture. Try a smaller file.',
            );
        }

        let previousScale = 0;
        for (const edge of [1600, 1200, 900, 600]) {
            const scale = Math.min(
                1,
                edge / longestSide,
                maxDimension / longestSide,
            );
            if (scale === previousScale) {
                continue;
            }

            previousScale = scale;
            canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
            canvas.height = Math.max(
                1,
                Math.round(image.naturalHeight * scale),
            );
            context.drawImage(image, 0, 0, canvas.width, canvas.height);

            const resized = await new Promise<Blob | null>((resolve) =>
                canvas.toBlob(resolve, 'image/webp', 0.82),
            );

            if (resized && resized.size <= maxBytes) {
                const stem =
                    file.name.replace(/\.[^.]+$/, '') || 'product-picture';
                const extension =
                    resized.type === 'image/webp' ? 'webp' : 'png';
                return new File([resized], `${stem}.${extension}`, {
                    type: resized.type,
                });
            }
        }

        throw new Error(
            'This picture could not be reduced enough to upload. Try a smaller file.',
        );
    } finally {
        URL.revokeObjectURL(source);
    }
}

export function encodeProductPicture(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        const readError = () =>
            reject(
                new Error('This picture could not be read. Try another file.'),
            );

        reader.onerror = readError;
        reader.onabort = readError;
        reader.onload = () => {
            if (typeof reader.result !== 'string') {
                readError();
                return;
            }

            resolve(reader.result.slice(reader.result.indexOf(',') + 1));
        };

        reader.readAsDataURL(file);
    });
}
