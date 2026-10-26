# OndeVai – Prompt log (Assignment 2: MVP)

Every prompt sent to an LLM for this assignment, in order. Prompts typed in Claude Code are added automatically by the hook in `.claude/settings.json`; prompts from planning conversations in Claude (chat) are added by hand.

| Field | Meaning |
|---|---|
| Date | Date and time (Europe/Lisbon) |
| Tool | Claude (chat) or Claude Code |
| Prompt | The prompt, word for word |
| Result | Short note on what came out of it |

---

## 2026-10-23 · Claude (chat) · Planning

**Prompt**
> This is assignment 2. I will start this on a day in the future, but already wanted to know if we can do this together and how you think we should do it... I have also added the slides from class as extra info. The teacher also talked about traps in the assignment when using AI. I didn't see anything for now...
>
> *Attachments: Assignment 2 – MVP (PDF), Class 3 – UX/UI slides (PDF)*

**Result:** Overview of likely AI traps (wrong stack for hosting, fake data, scope creep, empty tests, invisible process, unexplainable code, fake Continente integration, reachability), a proposed stack (PHP + PostgreSQL), MVP scope, first list of data tables and order of work.

---

## 2026-10-26 · Claude (chat) · Planning

**Prompt**
> Also create a running document, to save all the prompts I sent you for this assignment... So we now what we do.
>
> Maybe we first make a good plan of all the steps and i will also answer your questions:
>
> * If possible not using the feup server would be my preference...
> * Maybe we do it in my vscode with clode code? I will make a map Ondevai

**Result:** `docs/PLAN.md` (decisions, MVP scope, draft data tables, 13 steps with dates, folder structure, AI traps) and this prompt log. Hosting choice: Render (app, via Docker) + Neon (PostgreSQL), FEUP as fallback. Work in VS Code with Claude Code.

---

## 2026-10-26 · Claude (chat) · Step 0 set-up

**Prompt**
> windows, claude code and github are connected, I know python but php is told in class. I will start now

**Result:** Stack stays PHP (taught in class). Step 0 instructions for Windows: repository, PHP 8.3 + Composer, Neon database with branches instead of a local PostgreSQL install, Render account. Files: `.claude/settings.json` + `.claude/hooks/log_prompt.py` (automatic prompt logging in Claude Code) and `.gitignore`.

---

## 2026-10-26 11:09 · Claude Code

**Prompt**
> Test: is the prompt log working?

**Result:** Yes. The UserPromptSubmit hook added this entry to `docs/PROMPT_LOG.md` automatically.

---

## 2026-10-26 · Claude (chat) · Step 0 set-up (troubleshooting)

**Prompts** (short set-up questions and pasted terminal output, in order)
> In github its created with Ondevai

> give me again all steps

> *(pasted PowerShell output: `cd OndeVai` failed because the terminal was already in the folder; the zip file itself was committed and pushed)*

> *(pasted error: `php` is not recognized)*

> *(pasted output of `winget list php`: PHP 8.3 8.3.36 installed)*

> it works, next step?

> *(pasted error: `composer` is not recognized)*

> it works, next step?

> why not europe west London?

**Result:** Repository linked to `SimeonKillemaes/Ondevai`; zip unpacked and committed correctly; PHP 8.3 working after restarting the terminal; `php.ini` created with curl, mbstring, openssl, pdo_pgsql and pgsql enabled; Composer working; Neon project in Frankfurt (same region as Render, so app and database sit together) with branches `main`, `dev`, `test`; Render account; prompt-log hook tested.

---

## 2026-10-26 · Claude (chat) · Step 2 documents

**Prompt**
> step 0 is finished

**Result:** First drafts of `ARCHITECTURE.md` (stack, layers, folder structure, key decisions such as neighbourhood-based distance and the simulated till), `SPEC.md` (MVP user stories with acceptance criteria, traced to Assignment 1 IDs) and `CLAUDE.md` (project rules for Claude Code), to be reviewed and adjusted by me before the first build prompt.

---

## 2026-10-26 · Claude (chat) · Reviewing the step 1 decisions

**Prompts**
> *(pasted PowerShell error: `Remove-Item .\prompt-log-additions.md` – path not found)*

> 1. maybe use these ones: Because the giant merged historic parish (number 5 above) is too vast for practical navigation, the Official Porto Tourism Board (Visit Porto) officially promotes the city center using 8 descriptive tourism districts:
>    * Historic District (Ribeira/Miragaia)
>    * Downtown District (Baixa/Aliados)
>    * Republic District (Cedofeita area)
>    * Boavista District (Modern/Business)
>    * Atlantic District (Foz do Douro)
>    * Bonfim District (Local/Trendy)
>    * Campanhã District (Transit gateway)
>    * University District (Paranhos)
> 2. yes for the simple version
> 3. okay
> 4. yes
> 5. okay for first version
> 6. yes

**Result:** Location uses the eight Visit Porto districts plus Matosinhos (so the Fernanda/Inês story still fits), each with an approximate centre point. Other decisions confirmed: no receipt photo, no chat, Should stories included (cancel, rating, rewards page, public groups if time allows), base points only, deadline max 7 days. `ARCHITECTURE.md` and `SPEC.md` updated.

---

## 2026-10-26 · Claude (chat) · Location: address instead of districts

**Prompts**
> the only thing I am afraid for is that we are missing neighborhoods or tourist who don't know it. can't we work with adress alone or closest continente?

> yes

**Result:** Location changed from fixed districts to the user's address, converted once to coordinates with OpenStreetMap Nominatim (free), with "my usual Continente" as fallback when an address is not found. Helper feed now filters on the store the helper is going to and sorts requests by distance from that store to the requester's home. `ARCHITECTURE.md`, `SPEC.md` and `docs/PLAN.md` updated.

---
