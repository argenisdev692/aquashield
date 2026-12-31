/** The read-only gallery: a grid in the saved order, each image opening the viewer. */
import { useState } from 'react';
import ImageLightbox from '@/Components/ImageLightbox';
import ImagePreview, { PHOTO_GRID } from '@/Components/ImagePreview';

interface PortfolioGalleryProps {
    images: Modules.Portfolios.Data.PortfolioImageData[];
    title: string;
}

export default function PortfolioGallery({ images, title }: PortfolioGalleryProps) {
    const [viewing, setViewing] = useState<number | null>(null);

    if (images.length === 0) {
        return (
            <p className="text-sm text-surface-600 dark:text-surface-300">
                This portfolio has no images.
            </p>
        );
    }

    return (
        <>
            <ul className={PHOTO_GRID} aria-label={`${title} gallery`}>
                {images.map((item, index) => (
                    <li key={item.uuid}>
                        <ImagePreview
                            src={item.url}
                            alt={`${title}, image ${index + 1}`}
                            viewLabel={`Open image ${index + 1} of ${images.length}`}
                            fit="contain"
                            onView={() => setViewing(index)}
                        />
                    </li>
                ))}
            </ul>

            <ImageLightbox
                images={images.map((item, index) => ({
                    url: item.url,
                    alt: `${title}, image ${index + 1} of ${images.length}`,
                }))}
                title={title}
                index={viewing}
                onIndexChange={setViewing}
            />
        </>
    );
}
