# OpExOS web app (frontend)

React 19 + TypeScript (strict) + Vite + Tailwind CSS 4. Design tokens in `src/styles/globals.css`; components in `src/components/ui`; one folder per backend module in `src/features`. Design rules: `../docs/ux/design-system.md`.

```bash
npm install
npm run dev          # http://localhost:5173, proxies /api to http://127.0.0.1:8000
npm run typecheck && npm run lint && npm test
npx playwright test  # end-to-end, needs the seeded API running
```
