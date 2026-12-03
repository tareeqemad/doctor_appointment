import { usePage } from '@inertiajs/vue3';

const DEFAULT_WORDS = { person: 'patient', people: 'patients', visit: 'visit', visits: 'visits', a_visit: 'a visit' };

/**
 * The clinic's own words (Settings → Words & display), from the 'display' prop every page carries.
 * w(':People') → "Clients", w(':visits') → "sessions", w(':a_visit') → "an appointment"; :person, :people,
 * :visit, :visits, :a_visit and their
 * capitalised forms, as clinic_words() does on the server. showMrn(): whether record numbers show; oneProvider(): a
 * practice of one, where provider columns are left out. peoplePath(): the clinic's addresses for its people.
 */
export function useWords() {
    const page = usePage();
    const words = () => page.props.display?.words ?? DEFAULT_WORDS;
    const w = (text) =>
        text.replace(/:(person|people|visits|visit|a_visit)\b/gi, (_, key) => {
            const word = words()[key.toLowerCase()];
            return key[0] === key[0].toUpperCase() ? word[0].toUpperCase() + word.slice(1) : word;
        });
    const showMrn = () => page.props.display?.showMrn ?? true;
    /** One provider sees everyone: who a session is with goes without saying. */
    const oneProvider = () => page.props.display?.oneProvider ?? false;
    /**
     * An address under the clinic's word for its people (UseClinicPeopleWord on the server):
     * peoplePath() → /clients, peoplePath(`/${ulid}/care`) → /clients/01J…/care. Never write the word out.
     */
    const peoplePath = (path = '') => `/${words().people}${path}`;

    return { w, showMrn, oneProvider, peoplePath };
}
