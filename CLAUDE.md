@AGENTS.md

## Claude Code specifics

Claude Code does not read `AGENTS.md` automatically; this file is the one it
loads at session start, and the `@AGENTS.md` import above makes the router
above authoritative for Claude too. Everything in `AGENTS.md` applies as
written, in particular the required entry sequence through
`PROMPTS/iniciar.txt`.

- Active skill pack for this runtime: `.claude/skills/` (pack `claude` in
  `skills-library/packs/claude.json`, 39 skills). It covers PHP, MySQL/SQL,
  Docker, Alpine.js, Tailwind/CSS, API design, security, testing,
  performance, Git and architecture per the stack list in `AGENTS.md`, plus
  Flutter/Android/Firebase for the mobile app, and keeps the previously
  curated Claude-native `frontend-design`, `accessibility`, `seo`,
  `react-best-practices`, `tailwind-patterns`, `bash-defensive-patterns`,
  `nodejs-backend-patterns` and `php-pro` instead of duplicating them with
  the equivalent codex/gemini entries.
- Reapply or update this pack after a stack change with:
  `node skills-library/scripts/activate-pack.mjs --runtime claude --pack claude`.
  Do not point Claude at the full `skills-library/` tree; only
  `.claude/skills/` is an active discovery path for this runtime.
- `.claude/settings.json` enables the ECC plugin marketplace, which adds
  slash commands and agents (`/code-review`, `/plan`, subagents, etc.). Those
  are additive tooling and never override the entry sequence, scope gate or
  UIX contracts required by `PROMPTS/iniciar.txt` and `AGENTS.md`.
