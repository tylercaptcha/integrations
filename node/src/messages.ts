/** The help page of a refused visitor: in French, and in English for every other language. */
export const HELP_URL = "https://tylercaptcha.com/blocked/";
export const HELP_URL_EN = "https://tylercaptcha.com/en/blocked/";

export type Lang = "en" | "fr" | "de" | "es";

/** The refusal message in the languages of the widget: message, reference, contact (text, link), help. */
export const MESSAGES: Readonly<Record<Lang, readonly [string, string, string, string, string]>> = {
  en: ["Your submission could not be verified.", "Reference: {ref}.", "Contact the site: {url}.",
       "Contact the site", "What can I do?"],
  fr: ["Votre envoi n'a pas pu être vérifié.", "Référence : {ref}.", "Contacter le site : {url}.",
       "Contacter le site", "Que faire ?"],
  de: ["Ihre Übermittlung konnte nicht überprüft werden.", "Referenz: {ref}.", "Website kontaktieren: {url}.",
       "Website kontaktieren", "Was kann ich tun?"],
  es: ["No se ha podido verificar su envío.", "Referencia: {ref}.", "Contactar con el sitio: {url}.",
       "Contactar con el sitio", "¿Qué puedo hacer?"],
};

export const REFERENCE_RE = /^[0-9a-f]{8}$/;
export const SITE_KEY_RE = /^[A-Za-z0-9_]{4,64}$/;

export function lang(value: string | null | undefined): Lang {
  const code = (value ?? "").trim().toLowerCase().slice(0, 2);
  return code in MESSAGES ? (code as Lang) : "en";
}

/** HTML escaping shared by every SDK: & < > " (attributes are double-quoted). */
export function esc(text: string): string {
  return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}

/** The JSON body of a refusal. */
export interface Refusal {
  error: "refused";
  reference?: string;
  contact?: string;
  help: string;
}
