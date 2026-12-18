import { t as translate } from '@/lib/i18n';
import { useState, type ReactNode } from 'react';

export type Photo = { url: string; caption: string };

/** A main photo with thumbnails that swap it (legacy site.js [data-gallery]). */
export default function Gallery({
    photos,
    name,
    limit,
    wrapClass,
    mainClass,
    thumbsClass,
}: {
    photos: Photo[];
    name: string;
    limit?: number;
    wrapClass: string;
    mainClass?: string;
    thumbsClass: string;
}): ReactNode {
    const [current, setCurrent] = useState(0);
    const shown = limit ? photos.slice(0, limit) : photos;
    const main = photos[current] ?? photos[0];
    if (!main) return null;
    return (
        <div className={wrapClass}>
            <img
                className={mainClass}
                src={main.url}
                alt={main.caption || name}
            />
            {photos.length > 1 && (
                <div className={thumbsClass}>
                    {shown.map((photo, i) => (
                        <button
                            key={photo.url}
                            type="button"
                            className={i === current ? 'is-active' : ''}
                            aria-label={translate(":value1, photo :value2", { value1: name, value2: i + 1 })}
                            onClick={() => setCurrent(i)}
                        >
                            <img src={photo.url} alt="" loading="lazy" />
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
