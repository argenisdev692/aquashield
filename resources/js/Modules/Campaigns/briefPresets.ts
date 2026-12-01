/**
 * Default AquaShield briefs for the Houston storm-damage campaign.
 *
 * These are editable presets, not hidden system prompts: selecting one fills the
 * brief textarea and the funnel stage, and the user can still rewrite anything
 * before starting. "Generar guiones nuevos" clears the field and keeps the
 * selectors.
 */
export type BriefPreset = {
    readonly id: 'option-1' | 'option-2' | 'option-3' | 'new';
    readonly label: string;
    readonly stage: 'tofu' | 'mofu' | 'bofu' | 'loyalty';
    readonly summary: string;
    readonly brief: string;
};

export const BRIEF_PRESETS: readonly BriefPreset[] = [
    {
        id: 'option-1',
        label: 'Option 1 — More concise',
        stage: 'tofu',
        summary: 'Awareness · storm and hail damage in Houston',
        brief: '¿Las recientes tormentas y granizo han dañado tu hogar en Houston y sus alrededores? Te ayudamos a presentar y gestionar tu reclamo de seguro. En Aquashield Restoration, somos expertos en reparación e instalación de techos dañados por tormentas, daños por agua y remediación de moho. ¡INSPECCIÓN GRATIS para evaluar los daños! No esperes más para proteger tu hogar. ¡Contáctanos hoy mismo!',
    },
    {
        id: 'option-2',
        label: 'Option 2 — Urgency and benefit',
        stage: 'bofu',
        summary: 'Conversión · reclamo de seguro + inspección gratis',
        brief: '¿Preocupado por los daños que las recientes tormentas y el granizo han causado en tu hogar en Houston y alrededores? En Aquashield Restoration, te facilitamos el proceso: te ayudamos a presentar y gestionar tu reclamo de seguro. Somos expertos en la reparación e instalación de techos afectados por tormentas y agua, además de la remediación de moho. ¡Solicita tu INSPECCIÓN GRATIS para evaluar los daños! No arriesgues la seguridad de tu hogar, ¡contáctanos ahora!',
    },
    {
        id: 'option-3',
        label: 'Option 3 — Conversational',
        stage: 'mofu',
        summary: 'Consideración · cercano, confianza y llamada directa',
        brief: '¿Vives en Houston o sus alrededores y tu casa ha sufrido daños por las últimas tormentas y el granizo? ¡No te preocupes! En Aquashield Restoration, te ayudamos con tu reclamo ante el seguro. Somos especialistas en reparar e instalar techos dañados por tormentas, en solucionar problemas de agua y en la eliminación de moho. Ofrecemos una ¡INSPECCIÓN GRATIS! para que sepas el alcance de los daños. ¡Protege tu hogar! Llámanos hoy mismo.',
    },
    {
        id: 'new',
        label: 'Generate new scripts',
        stage: 'tofu',
        summary: 'Empieza con un brief en blanco',
        brief: '',
    },
] as const;

export const presetById = (id: BriefPreset['id']): BriefPreset =>
    BRIEF_PRESETS.find((preset) => preset.id === id) ?? BRIEF_PRESETS[0];
