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
