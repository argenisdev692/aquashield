import { z } from 'zod';

/**
 * Client mirror of `Shared\Application\Rules\PersonName`.
 *
 * The server stays authoritative; this copy shapes the text while it is typed
 * and fails fast with the same contract: letters, with a single space,
 * apostrophe or hyphen between them, 50 characters, no letter three times in a
 * row. Keep both in step.
 */
export const PERSON_NAME_MAX = 50;

export const PERSON_NAME_PATTERN = /^\p{L}+(?:[ '-]\p{L}+)*$/u;

const STRETCHED_LETTER = /(\p{L})\1\1/iu;

export const PERSON_NAME_FORMAT_MESSAGE =
    'Use letters, with a space, apostrophe or hyphen only between them.';
export const PERSON_NAME_LENGTH_MESSAGE = `Use at most ${PERSON_NAME_MAX} characters, spaces included.`;
export const PERSON_NAME_REPEAT_MESSAGE = 'Do not repeat a letter more than twice in a row.';

/* Phone keyboards type a curly apostrophe by default. */
const straighten = (value: string): string => value.normalize('NFC').replace(/[‘’]/g, "'");

const upper = (letter: string): string => letter.toLocaleUpperCase('en-US');

/*
 * Capitals open a word and each hyphenated part. After an apostrophe only a
 * one-letter prefix takes one: "O'Brien" and "D'Angelo", but "Ka'iulani".
 */
const capitalize = (value: string): string =>
    value
        .replace(
            /(^|[ -])(\p{Ll})/gu,
            (_match, lead: string, letter: string) => lead + upper(letter),
        )
        .replace(
            /((?:^|[ -])\p{L}')(\p{Ll})/gu,
            (_match, lead: string, letter: string) => lead + upper(letter),
        );

/**
 * Upper-cases the first letter of each word and leaves the rest as typed, so an
 * acronym such as "HVAC" survives. For free text such as an occupation.
 */
export const capitalizeWords = (value: string): string =>
    value.replace(
        /(^|[\s\-/(])(\p{Ll})/gu,
        (_match, lead: string, letter: string) => lead + upper(letter),
    );

/**
 * Applied on every keystroke: refuses what a name cannot hold and capitalizes
 * it. A trailing separator stays, or the next part could never be typed.
 */
export const formatPersonNameInput = (value: string): string =>
    capitalize(
        straighten(value)
            .replace(/[^\p{L} '-]/gu, '')
            .replace(/^[ '-]+/, '')
            .replace(/([ '-])[ '-]+/g, '$1')
            .replace(/(\p{L})\1{2,}/giu, (run) => run.slice(0, 2)),
    ).slice(0, PERSON_NAME_MAX);

/**
 * Applied on blur: trims, and Title Cases a word typed in a single case. Mixed
 * case such as "McDonald" is the person's own.
 */
export const normalizePersonName = (value: string): string =>
    straighten(value)
        .replace(/\s+/g, ' ')
        .replace(/^[ '-]+|[ '-]+$/g, '')
        .split(' ')
        .map((word) => {
            const singleCase = word === word.toLowerCase() || word === word.toUpperCase();

            return capitalize(singleCase ? word.toLowerCase() : word);
        })
        .join(' ');

/** For an optional name: empty is allowed, anything typed follows the contract. */
export const optionalPersonNameSchema = z
    .string()
    .trim()
    .max(PERSON_NAME_MAX, PERSON_NAME_LENGTH_MESSAGE)
    .refine((value) => value === '' || PERSON_NAME_PATTERN.test(value), PERSON_NAME_FORMAT_MESSAGE)
    .refine((value) => !STRETCHED_LETTER.test(value), PERSON_NAME_REPEAT_MESSAGE);

export const personNameSchema = (label: string) =>
    z.string().trim().min(1, `Enter a ${label}`).pipe(optionalPersonNameSchema);
