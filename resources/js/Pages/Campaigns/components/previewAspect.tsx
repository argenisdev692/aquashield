/**
 * The canvas a scene must be reviewed at. The Studio used `aspect-video`
 * unconditionally, so a 9:16 Reel was cropped to its middle third by
 * `object-cover`. Unknown values fall back to landscape rather than producing
 * an arbitrary aspect class.
 */
export const previewAspectClass = (aspectRatio: string): string => {
    switch (aspectRatio) {
        case '9:16':
            return 'aspect-[9/16]';
        case '1:1':
            return 'aspect-square';
        case '16:9':
            return 'aspect-video';
        default:
            return 'aspect-video';
    }
};
