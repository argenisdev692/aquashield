/**
 * A first or last name. The text is capitalized and filtered as it is typed and
 * tidied on blur; `TextField` keeps the caret where the user is editing.
 */
import type { ComponentProps } from 'react';
import { formatPersonNameInput, normalizePersonName, PERSON_NAME_MAX } from '@/lib/names';
import TextField from './TextField';

type PersonNameFieldProps = Omit<
    ComponentProps<typeof TextField>,
    'type' | 'format' | 'maxLength' | 'autoCapitalize' | 'onBlur'
> & {
    /** Receives the tidied name, which may not have reached `value` yet. */
    onBlur?: (name: string) => void;
};

export default function PersonNameField({ onBlur, ...props }: PersonNameFieldProps) {
    return (
        <TextField
            {...props}
            autoCapitalize="words"
            maxLength={PERSON_NAME_MAX}
            format={formatPersonNameInput}
            onBlur={() => {
                const tidy = normalizePersonName(props.value);

                if (tidy !== props.value) {
                    props.onChange(tidy);
                }

                onBlur?.(tidy);
            }}
        />
    );
}
