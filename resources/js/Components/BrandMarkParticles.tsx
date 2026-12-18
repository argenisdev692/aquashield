/**
 * BrandMarkParticles — the shield as a cloud of water, sampled from the logo's
 * own alpha channel. React Three Fiber port of the Vue/Three version.
 *
 * It assembles once and holds: motion that starts by itself must end within
 * five seconds (WCAG 2.2.2). After that only the pointer moves it.
 */
import { useRef, useEffect, useState, useEffectEvent } from 'react';
import {
    Points,
    BufferGeometry,
    BufferAttribute,
    CanvasTexture,
    Color,
    PointsMaterial,
    SRGBColorSpace,
    AdditiveBlending,
} from 'three';
import { useFrame } from '@react-three/fiber';

interface BrandMarkParticlesProps {
    onReady?: () => void;
}

const MARK_SRC = '/img/logo-mark.webp';
const ART_HEIGHT = 4;
const SAMPLE_STEP = 2;
const ASSEMBLE_SECONDS = 2.4;

/* The per-frame data: where each drop starts, where it lands, and its phase. */
interface Cloud {
    position: BufferAttribute;
    targets: Float32Array;
    scatters: Float32Array;
    seeds: Float32Array;
}

const cssToken = (name: string): string =>
    getComputedStyle(document.documentElement).getPropertyValue(name).trim();

const smoothstep = (edge0: number, edge1: number, value: number): number => {
    const x = Math.min(1, Math.max(0, (value - edge0) / (edge1 - edge0)));
    return x * x * (3 - 2 * x);
};

const sprite = (color: string): CanvasTexture => {
    const canvas = document.createElement('canvas');
    canvas.width = 64;
    canvas.height = 64;
    const context = canvas.getContext('2d');
    if (context) {
        const gradient = context.createRadialGradient(32, 32, 0, 32, 32, 32);
        gradient.addColorStop(0, color);
        gradient.addColorStop(0.55, color);
        gradient.addColorStop(1, 'transparent');
        context.fillStyle = gradient;
        context.fillRect(0, 0, 64, 64);
    }
    const texture = new CanvasTexture(canvas);
    texture.colorSpace = SRGBColorSpace;
    return texture;
};

/** Samples the logo's alpha into points. Null when there is nothing to draw. */
const buildCloud = (image: HTMLImageElement): { points: Points; cloud: Cloud } | null => {
    const canvas = document.createElement('canvas');
    canvas.width = image.naturalWidth;
    canvas.height = image.naturalHeight;

    const context = canvas.getContext('2d', { willReadFrequently: true });
    if (!context) return null;

    context.drawImage(image, 0, 0);
    const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;

    const palette = [
        '--color-aq-accent',
        '--color-aq-accent-soft',
        '--color-aq-success',
        '--color-aq-ink',
    ]
        .map(cssToken)
        .filter((value) => value.length > 0)
        .map((value) => new Color(value));

    const base = palette[0];
    const sheen = cssToken('--color-aq-sheen');

    if (!base || sheen.length === 0) return null;

    const scale = ART_HEIGHT / canvas.height;
    const centerX = canvas.width / 2;
    const centerY = canvas.height / 2;

    const targetValues: number[] = [];
    const currentValues: number[] = [];
    const scatterValues: number[] = [];
    const colorValues: number[] = [];
    const seedValues: number[] = [];

    for (let y = 0; y < canvas.height; y += SAMPLE_STEP) {
        for (let x = 0; x < canvas.width; x += SAMPLE_STEP) {
            const alpha = pixels[(y * canvas.width + x) * 4 + 3];
            if (alpha < 140) continue;

            const targetX = (x - centerX) * scale;
            const targetY = (centerY - y) * scale;

            const angle = Math.random() * Math.PI * 2;
            const radius = 1.2 + Math.random() * 1.6;
            const scatterX = Math.cos(angle) * radius;
            const scatterY = Math.sin(angle) * radius * 0.95;
            const scatterZ = (Math.random() - 0.5) * 1.4;

            targetValues.push(targetX, targetY, (Math.random() - 0.5) * 0.06);
            currentValues.push(scatterX, scatterY, scatterZ);
            scatterValues.push(scatterX, scatterY, scatterZ);

            const color = palette[Math.floor(Math.random() * palette.length)] ?? base;
            colorValues.push(color.r, color.g, color.b);
            seedValues.push(Math.random() * Math.PI * 2);
        }
    }

    if (seedValues.length === 0) return null;

    const position = new BufferAttribute(new Float32Array(currentValues), 3);
    const geometry = new BufferGeometry();
    geometry.setAttribute('position', position);
    geometry.setAttribute('color', new BufferAttribute(new Float32Array(colorValues), 3));

    const material = new PointsMaterial({
        size: 0.062,
        map: sprite(sheen),
        transparent: true,
        depthWrite: false,
        blending: AdditiveBlending,
        vertexColors: true,
        sizeAttenuation: true,
        opacity: 0.98,
    });

    const points = new Points(geometry, material);
    points.frustumCulled = false;

    return {
        points,
        cloud: {
            position,
            targets: new Float32Array(targetValues),
            scatters: new Float32Array(scatterValues),
            seeds: new Float32Array(seedValues),
        },
    };
};

/* `<primitive>` does not dispose what it carries, so the owner does. */
const release = (points: Points): void => {
    points.geometry.dispose();

    if (points.material instanceof PointsMaterial) {
        points.material.map?.dispose();
        points.material.dispose();
    }
};

export default function BrandMarkParticles({ onReady }: BrandMarkParticlesProps) {
    const ref = useRef<Points | null>(null);
    const cloudRef = useRef<Cloud | null>(null);
    const settled = useRef(false);
    const [points, setPoints] = useState<Points | null>(null);

    const notifyReady = useEffectEvent((): void => onReady?.());

    useEffect(() => {
        let built: Points | null = null;
        const image = new Image();
        image.decoding = 'async';

        // Handler before source: a cached image can load before a later line.
        image.onload = () => {
            const result = buildCloud(image);
            if (!result) return;

            built = result.points;
            cloudRef.current = result.cloud;
            settled.current = false;
            setPoints(built);
            notifyReady();
        };
        image.src = MARK_SRC;

        return () => {
            // A late load must not build geometry nothing will ever release.
            image.onload = null;
            cloudRef.current = null;

            if (built) release(built);
        };
    }, []);

    useFrame((state) => {
        const cloud = cloudRef.current;
        if (!cloud) return;

        const time = state.clock.getElapsedTime();
        const assemble = smoothstep(0, ASSEMBLE_SECONDS, time);
        const positions = cloud.position.array as Float32Array;

        if (!settled.current) {
            for (let index = 0; index < cloud.seeds.length; index += 1) {
                const offset = index * 3;
                const targetX = cloud.targets[offset];
                const targetY = cloud.targets[offset + 1];
                const targetZ = cloud.targets[offset + 2];
                const scatterX = cloud.scatters[offset];
                const scatterY = cloud.scatters[offset + 1];
                const scatterZ = cloud.scatters[offset + 2];
                const seed = cloud.seeds[index];

                const drift = (1 - assemble) * 0.22;

                positions[offset] =
                    scatterX +
                    (targetX - scatterX) * assemble +
                    Math.sin(time * 0.7 + seed) * drift;
                positions[offset + 1] =
                    scatterY +
                    (targetY - scatterY) * assemble +
                    Math.cos(time * 0.6 + seed) * drift;
                positions[offset + 2] = scatterZ + (targetZ - scatterZ) * assemble;
            }

            cloud.position.needsUpdate = true;

            settled.current = assemble === 1;
        }

        if (ref.current) {
            const targetRotationY = state.pointer.x * 0.22;
            const targetRotationX = -state.pointer.y * 0.16;

            ref.current.rotation.y += (targetRotationY - ref.current.rotation.y) * 0.06;
            ref.current.rotation.x += (targetRotationX - ref.current.rotation.x) * 0.06;
        }
    });

    return points ? <primitive ref={ref} object={points} /> : null;
}
