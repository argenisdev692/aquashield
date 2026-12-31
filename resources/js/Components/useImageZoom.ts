/**
 * Zoom and pan of one picture inside a fixed stage, on Pointer Events: wheel,
 * double click, pinch, drag, swipe and keys. The picture is drawn with
 * `object-contain` and scaled from its centre, so every point here is measured
 * from the centre of the stage. The stage needs `touch-action: none`.
 *
 * The geometry is measured in the event handler and handed to pure updaters,
 * so no state updater reads the DOM.
 */
import { useEffect, useRef, useState } from 'react';

export const MIN_ZOOM = 1;
export const MAX_ZOOM = 5;

const BUTTON_STEP = 1.5;
const DOUBLE_CLICK_ZOOM = 2.5;
const PAN_STEP = 80;
const SWIPE_DISTANCE = 60;
/** A press that moved less than this is a tap, not a drag. */
const TAP_SLOP = 6;

interface Point {
    x: number;
    y: number;
}

interface View extends Point {
    scale: number;
}

/** The stage, and the size the picture is drawn at before any zoom. */
interface Geometry {
    left: number;
    top: number;
    width: number;
    height: number;
    pictureWidth: number;
    pictureHeight: number;
}

const FITTED: View = { scale: MIN_ZOOM, x: 0, y: 0 };
const CENTRE: Point = { x: 0, y: 0 };

const clamp = (value: number, limit: number): number => Math.min(limit, Math.max(-limit, value));

const bound = (scale: number): number => Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, scale));

const distance = (from: Point, to: Point): number => Math.hypot(to.x - from.x, to.y - from.y);

const middle = (one: Point, other: Point): Point => ({
    x: (one.x + other.x) / 2,
    y: (one.y + other.y) / 2,
});

function measure(stage: HTMLElement | null, image: HTMLImageElement | null): Geometry {
    const box = stage?.getBoundingClientRect();
    const { left = 0, top = 0, width = 0, height = 0 } = box ?? {};
    const naturalWidth = image?.naturalWidth ?? 0;
    const naturalHeight = image?.naturalHeight ?? 0;
    const known = naturalWidth > 0 && naturalHeight > 0;
    const fit = known ? Math.min(width / naturalWidth, height / naturalHeight) : 0;

    return {
        left,
        top,
        width,
        height,
        pictureWidth: known ? naturalWidth * fit : width,
        pictureHeight: known ? naturalHeight * fit : height,
    };
}

const fromCentre = (geometry: Geometry, event: { clientX: number; clientY: number }): Point => ({
    x: event.clientX - geometry.left - geometry.width / 2,
    y: event.clientY - geometry.top - geometry.height / 2,
});

/** A view that keeps the picture's edge from leaving the edge of the stage. */
function place(geometry: Geometry, scale: number, x: number, y: number): View {
    // Rounded, so zooming in and back out lands exactly on the fitted size.
    const bounded = bound(Math.round(scale * 1000) / 1000);

    return {
        scale: bounded,
        x: clamp(x, Math.max(0, (geometry.pictureWidth * bounded - geometry.width) / 2)),
        y: clamp(y, Math.max(0, (geometry.pictureHeight * bounded - geometry.height) / 2)),
    };
}

/** Zooms so that the part of the picture under `point` stays there. */
function zoomAt(view: View, geometry: Geometry, scale: number, point: Point): View {
    const ratio = bound(scale) / view.scale;

    return place(
        geometry,
        scale,
        point.x - (point.x - view.x) * ratio,
        point.y - (point.y - view.y) * ratio,
    );
}

const panBy = (view: View, geometry: Geometry, x: number, y: number): View =>
    place(geometry, view.scale, view.x + x, view.y + y);

/**
 * `source` names the picture on show: a new one starts fitted.
 */
export function useImageZoom(
    source: string | undefined,
    { onSwipe }: { onSwipe?: (step: -1 | 1) => void } = {},
) {
    const [stage, setStage] = useState<HTMLDivElement | null>(null);
    const imageRef = useRef<HTMLImageElement>(null);
    const pointers = useRef(new Map<number, Point>());
    const press = useRef({ start: CENTRE, travelled: 0, pinched: false });
    const [view, setView] = useState(FITTED);
    const [dragging, setDragging] = useState(false);
    const [shown, setShown] = useState(source);

    // Adjusted while rendering, so a new picture never shows the old zoom.
    if (shown !== source) {
        setShown(source);
        setView(FITTED);
        setDragging(false);
    }

    const geometry = (): Geometry => measure(stage, imageRef.current);

    useEffect(() => {
        if (stage === null) {
            return;
        }

        // Native and not `onWheel`: React's wheel listener is passive, so it
        // could not stop the page behind from scrolling.
        const onWheel = (event: WheelEvent): void => {
            event.preventDefault();
            // Lines in some browsers; a trackpad pinch arrives as small ctrl+wheel steps.
            const pixels = event.deltaMode === 1 ? event.deltaY * 16 : event.deltaY;
            const factor = Math.exp(-pixels * (event.ctrlKey ? 0.01 : 0.002));
            const box = measure(stage, imageRef.current);
            const point = fromCentre(box, event);
            setView((current) => zoomAt(current, box, current.scale * factor, point));
        };

        const held = pointers.current;
        stage.addEventListener('wheel', onWheel, { passive: false });

        return () => {
            stage.removeEventListener('wheel', onWheel);
            held.clear();
        };
    }, [stage]);

    const zoomed = view.scale > MIN_ZOOM;

    const zoomBy = (factor: number): void => {
        const box = geometry();
        setView((current) => zoomAt(current, box, current.scale * factor, CENTRE));
    };

    const pan = (x: number, y: number): void => {
        const box = geometry();
        setView((current) => panBy(current, box, x, y));
    };

    const zoomIn = (): void => zoomBy(BUTTON_STEP);
    const zoomOut = (): void => zoomBy(1 / BUTTON_STEP);
    const reset = (): void => setView(FITTED);

    /** `+`, `-`, `0` and, while zoomed, the arrows. Returns whether the key was used. */
    const handleKey = (key: string): boolean => {
        if (key === '+' || key === '=') {
            zoomIn();
        } else if (key === '-') {
            zoomOut();
        } else if (key === '0') {
            reset();
        } else if (zoomed && key === 'ArrowLeft') {
            pan(PAN_STEP, 0);
        } else if (zoomed && key === 'ArrowRight') {
            pan(-PAN_STEP, 0);
        } else if (zoomed && key === 'ArrowUp') {
            pan(0, PAN_STEP);
        } else if (zoomed && key === 'ArrowDown') {
            pan(0, -PAN_STEP);
        } else {
            return false;
        }

        return true;
    };

    const release = (event: React.PointerEvent): boolean => {
        const held = pointers.current.delete(event.pointerId);
        setDragging(pointers.current.size > 0);

        return held;
    };

    const gestures = {
        onPointerDown: (event: React.PointerEvent): void => {
            if (event.button !== 0) {
                return;
            }

            stage?.setPointerCapture?.(event.pointerId);
            const point = fromCentre(geometry(), event);
            pointers.current.set(event.pointerId, point);
            setDragging(true);

            if (pointers.current.size === 1) {
                press.current = { start: point, travelled: 0, pinched: false };
            } else {
                press.current.pinched = true;
            }
        },
        onPointerMove: (event: React.PointerEvent): void => {
            const previous = pointers.current.get(event.pointerId);

            if (previous === undefined) {
                return;
            }

            const box = geometry();
            const point = fromCentre(box, event);
            const other = [...pointers.current].find(([id]) => id !== event.pointerId)?.[1];
            pointers.current.set(event.pointerId, point);
            press.current.travelled = Math.max(
                press.current.travelled,
                distance(press.current.start, point),
            );

            if (other === undefined) {
                setView((current) =>
                    panBy(current, box, point.x - previous.x, point.y - previous.y),
                );

                return;
            }

            const before = distance(previous, other);
            const from = middle(previous, other);
            const to = middle(point, other);

            if (before > 0) {
                const factor = distance(point, other) / before;
                setView((current) =>
                    panBy(
                        zoomAt(current, box, current.scale * factor, from),
                        box,
                        to.x - from.x,
                        to.y - from.y,
                    ),
                );
            }
        },
        onPointerUp: (event: React.PointerEvent): void => {
            if (!release(event) || pointers.current.size > 0 || press.current.pinched) {
                return;
            }

            const end = fromCentre(geometry(), event);
            const x = end.x - press.current.start.x;
            const y = end.y - press.current.start.y;

            if (zoomed) {
                // A tap brings that spot to the centre: panning without dragging.
                if (press.current.travelled < TAP_SLOP) {
                    pan(-end.x, -end.y);
                }
            } else if (
                event.pointerType !== 'mouse' &&
                Math.abs(x) > SWIPE_DISTANCE &&
                Math.abs(x) > Math.abs(y)
            ) {
                onSwipe?.(x < 0 ? 1 : -1);
            }
        },
        onPointerCancel: (event: React.PointerEvent): void => {
            release(event);
        },
        onDoubleClick: (event: React.MouseEvent): void => {
            if (zoomed) {
                reset();

                return;
            }

            const box = geometry();
            const point = fromCentre(box, event);
            setView((current) => zoomAt(current, box, DOUBLE_CLICK_ZOOM, point));
        },
    };

    return {
        scale: view.scale,
        zoomed,
        transform: `translate3d(${view.x}px, ${view.y}px, 0) scale(${view.scale})`,
        dragging,
        stageRef: setStage,
        imageRef,
        zoomIn,
        zoomOut,
        reset,
        handleKey,
        gestures,
    };
}
