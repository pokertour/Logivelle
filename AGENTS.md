# Logivelle

- Use `<x-link href="/path">` for every internal GET link. It applies Livewire Navigate, the current page marker and sidebar transitions. Use `$this->redirect($url, navigate: true)` from Livewire actions.
- Keep external redirects, downloads and state-changing forms on their native HTTP flows. Do not prefetch authentication or mutation endpoints.
- Use the shared shell for authenticated screens. Keep scripts compatible with repeated Livewire navigation and respect reduced motion.
- Use English translation keys and supply French translations in lang/fr.json. Keep documentation in English.
- Run the Laravel feature suite and the Vite build after UI changes.
