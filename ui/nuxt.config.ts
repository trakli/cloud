export default defineNuxtConfig({
  i18n: {
    langDir: 'locales',
    locales: ['en', 'fr', 'es', 'de', 'pt', 'it', 'ar'].map((code) => ({
      code,
      file: `${code}.json`
    }))
  }
});
