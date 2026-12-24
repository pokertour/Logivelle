# Logivelle

- Use `<x-link href="/path">` for every internal GET link. It applies Livewire Navigate, the current page marker and sidebar transitions. Use `$this->redirect($url, navigate: true)` from Livewire actions.
- Keep external redirects, downloads and state-changing forms on their native HTTP flows. Do not prefetch authentication or mutation endpoints.
- Use the shared shell for authenticated screens. Keep scripts compatible with repeated Livewire navigation and respect reduced motion.
- Use English translation keys and supply French translations in lang/fr.json. Keep documentation in English.
- Run the Laravel feature suite and the Vite build after UI changes.

## MCP coverage

- For every new feature, evaluate whether it needs a read-only MCP tool or an extension to an existing one. Document the decision, tool schema and permission boundary in docs/mcp.md. Add positive and cross-application denial tests for every new surface.
- Use the OAuth user's live permissions on every call. Never expose credentials, raw archives, unassigned sources to members or arbitrary commands. Do not introduce write tools without explicit approval.

## Lightweight deployments

- Evaluate the memory, storage and process cost of each feature. Keep the default SQLite installation self-contained. PostgreSQL and MariaDB deployments add only the database container. Keep Redis optional and disabled by default.

## Release documentation

- For each feature, update the English guides, README and the GitHub Pages product tour on the gh-pages branch. Capture the current UI with synthetic data when screens change. Verify the tour, image links and mobile layout before publishing. Keep the installation example aligned with the released Compose file and setup script.
