/**
 * US display format for the public pages. The authenticated form kit uses
 * libphonenumber-js (`PhoneField`); this stays dependency-free so the welcome
 * bundle does not pull the phone metadata for one label.
 */
export function formatUsPhone(phone: string): string {
    const digits = phone.replace(/\D/g, '');
    const national = digits.length === 11 && digits.startsWith('1') ? digits.slice(1) : digits;

    return national.length === 10
        ? `(${national.slice(0, 3)}) ${national.slice(3, 6)}-${national.slice(6)}`
        : phone;
}
