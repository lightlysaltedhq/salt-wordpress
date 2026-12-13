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

- Only the designated product orchestrator writes shared Notion progress. On start or resume, check the latest request and live record for the owner, outcome, evidence and next decision. Transfer ownership explicitly. If unclear, investigate and report without writing.
- Give every worker, including nested agents, a brief with the role, outcome, source, scope, permissions, acceptance checks, stopping point and return route. Pass on the single-writer and no-merge rules. Builders and reviewers return revisions, checks, gaps and remaining work to the orchestrator.
- The Space coordinates dependencies and raises blockers, decisions, approval requests and unexpected failures. Leave direction, Rank, Priority, ownership and Epic links to Ollie.
- Push checked, in-scope work to the task's own feature branch without asking again. Respect explicit holds and stricter local restrictions. Never force-push or push product work directly to a base, protected or release branch.
- Only Ollie merges, outside Amp. No Amp agent may merge, enable auto-merge, queue a merge or delegate merging. Get specific approval for each PR creation, tag, publication, migration and deployment.
- Focus on one primary outcome. Follow explicit assignments; otherwise finish active work, then select ready work by open Epic Rank (lowest first) and Work Item Priority. Take prerequisites blocking another product first. Independent fixes and release checks can run alongside the main outcome. Use `next-work-units` for batches or plans.

### Delivery lifecycle

- Use Backlog for retained work, To Do for selected ready work, In Progress when implementation starts, Blocked for a named prerequisite or decision, and In Review while review, release or verification remains.
- A merge alone never closes release work. Before Done, verify that the release tag contains the change, all acceptance checks pass and any required publication, deployment and canary sign-off are confirmed.
- After each handoff, merge, tag or deployment, the orchestrator rereads Notion and verifies the evidence, including changes made elsewhere. Record each stage and remaining checks separately, say “CI not confirmed” when unavailable and read back each update.
- Move a Backlog Epic to In progress when work starts. Return dormant scope with only Backlog follow-ups to Backlog. Close only when all required items and the Epic's own acceptance criteria are met. Ask before reopening Done or Parked Epics.
