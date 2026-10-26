"""Claude Code hook: append every prompt typed in Claude Code to docs/PROMPT_LOG.md.

Runs on the UserPromptSubmit event (see .claude/settings.json).
Claude Code sends a JSON object on stdin; the typed text is in the "prompt" field.
The script never blocks a prompt: whatever happens, it exits with code 0
and prints nothing (anything printed would be added to Claude's context).
"""
import json
import os
import sys
from datetime import datetime


def main() -> None:
    try:
        raw = sys.stdin.buffer.read().decode("utf-8", errors="replace")
        data = json.loads(raw) if raw.strip() else {}
    except Exception:
        return

    prompt = (data.get("prompt") or "").strip()
    if not prompt:
        return

    project_dir = os.environ.get("CLAUDE_PROJECT_DIR") or data.get("cwd") or os.getcwd()
    log_path = os.path.join(project_dir, "docs", "PROMPT_LOG.md")
    os.makedirs(os.path.dirname(log_path), exist_ok=True)

    quoted = "\n".join("> " + line if line else ">" for line in prompt.splitlines())
    stamp = datetime.now().strftime("%Y-%m-%d %H:%M")
    entry = (
        f"\n## {stamp} · Claude Code\n\n"
        f"**Prompt**\n{quoted}\n\n"
        f"**Result:** _(add a short note)_\n\n---\n"
    )

    try:
        with open(log_path, "a", encoding="utf-8") as f:
            f.write(entry)
    except Exception:
        return


if __name__ == "__main__":
    main()
    sys.exit(0)
