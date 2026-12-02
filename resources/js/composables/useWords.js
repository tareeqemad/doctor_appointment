import { usePage } from '@inertiajs/vue3';

const PATIENT = { person: 'patient', people: 'patients' };

/**
 * The clinic's own words (Settings → Words & display), from the 'display' prop every page carries.
 * w(':People') → "Clients" when the clinic says client; :person, :people and their capitalised
 * forms, as clinic_words() does on the server. showMrn(): whether record numbers show; oneProvider(): a
 * practice of one, where provider columns are left out.
 */
export function useWords() {
    const page = usePage();
    const words = () => page.props.display?.people ?? PATIENT;
    const w = (text) =>
        text.replace(/:(person|people)\b/gi, (_, key) => {
            const word = words()[key.toLowerCase()];
            return key[0] === key[0].toUpperCase() ? word[0].toUpperCase() + word.slice(1) : word;
        });
    const showMrn = () => page.props.display?.showMrn ?? true;
    /** One provider sees everyone: who a session is with goes without saying. */
    const oneProvider = () => page.props.display?.oneProvider ?? false;

    return { w, showMrn, oneProvider };
}
