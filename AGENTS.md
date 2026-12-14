# Salt for WordPress

Salt for WordPress: the opinionated WordPress parent theme for the Lightly Salted fleet, customised per site through child themes.

## Planning and the next piece of work

This repository has no build register or decision log, and must not get one again. Planning lives
in Notion; records live in the private docs repository.

- **Plan of record:** Notion. Product: [Salt for WordPress](https://app.notion.com/p/3f12cdcdfb54818ba656fc2f92cf33e3).
  [Work Items](https://app.notion.com/p/35b6853b9c1b477eaa8fea44c904ad3f)
  (data source `collection://d4ee0676-be6c-49b2-9d02-90d0bf65bd8d`) filtered by Product, and
  [Epics](https://app.notion.com/p/537644df5f9c49ab96b9215e59f6c36f)
  (`collection://93cde8d5-7927-40b3-858f-3d8415cc0c36`).
- **Records:** Agency records (decision logs, retired registers, build logs) live in the private repository `lightlysaltedhq/docs` (local clone `~/Work/Docs`). This product has no folder there yet; create `salt-for-wordpress/` when it first needs a decision log, and never keep one in this repository.

### Product orchestration

- Use branch names without `/` until you verify that `vercel.json` blocks previews for branches containing `/` with `"**": false`. `"*": false` is insufficient.
- If 1Password times out, retry once. If it remains unavailable, stop and report the blocker. Never substitute another credential.
- Follow the global operating model and `coordinate-delivery` for ownership and handoffs. Only the designated product orchestrator writes shared Notion progress. Pass Studio-only execution, single-writer and no-merge limits to every worker, including nested agents.
- The Space coordinates dependencies and raises blockers, decisions, approval requests and unexpected failures. Leave direction, Rank, Priority, ownership and Epic links to Ollie.
- Before pushing or opening or updating a PR, verify the target and check automatic effects. Respect explicit holds and stricter project gates. Stop before any unapproved deployment, release, migration or other consequential action.
- After checks and required reviews, push to the task's own feature branch and open or update its matching PR without asking again. Link related PRs. Ask Ollie before opening a second PR for the same task in this repo. Never force-push or push product work directly to base, protected or release branches.
- Only Ollie merges, outside Amp. Never merge, enable auto-merge, queue or delegate merges. Tags, release publication, migrations and deployments each require specific approval.
- Follow explicit assignments. Finish active work and its prerequisites first, then use open Epic Rank (lowest first) and existing Work Item Priority where set. Refer cross-product dependencies to their owners. A blocker does not authorise skipping to another Epic.
- For build requests, use `drive-build`. On handoff, confirm the receiving thread knows the owner, mode, boundary, holds and next permitted action before it acts. Only Drive may advance to another in-scope Epic after verification and replanning.

### Delivery lifecycle

- Use Backlog for retained work, To Do for selected ready work, In Progress when implementation starts, Blocked for a named prerequisite or decision, and In Review while review, release or verification remains.
- Verify the agreed acceptance criteria before Done. For release work, also verify that the tag contains the change and confirm any required publication, deployment, adoption and canary sign-off. A merge alone is insufficient.
- After each handoff, merge, tag or deployment, the orchestrator rereads Notion and verifies the evidence, including changes made elsewhere. Record each stage and remaining checks separately, say “CI not confirmed” when unavailable and read back each update.
- Follow `notion-progress`: move a Backlog, Discovery or Planned Epic to In progress when execution starts. Close it only when every required item is Done and the Epic's own criteria pass. Propose other transitions to Ollie, including returning dormant Epics to Backlog or reopening Done or Parked Epics. Do not apply them.
