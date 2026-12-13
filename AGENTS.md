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

- Only the product orchestrator writes this product's Notion records. Builders implement and test. Builders, reviewers and the PR merger send the orchestrator findings, Work Items, PRs, commits, checks and release evidence. The Space coordinates cross-product dependencies and raises decisions, blockers, release requests and unexpected failures with the owner.
- Leave Rank, Priority, ownership and Epic links to the owner. Get specific approval for each push, PR, merge, tag, publication, migration and deployment. Approval does not override access restrictions.
- Focus on one primary outcome. Follow explicit assignments; otherwise finish active work, then select ready work by open Epic Rank (lowest first) and Work Item Priority. Take prerequisites blocking another product first. Independent fixes and release checks can run alongside the main outcome. Use `next-work-units` for batches or plans.

### Delivery lifecycle

- Use Backlog for retained work, To Do for selected ready work, In Progress when implementation starts, Blocked for a named prerequisite or decision, and In Review while review, release or verification remains.
- A merge alone never closes release work. Before Done, verify that the release tag contains the change, all acceptance checks pass and any required publication, deployment and canary sign-off are confirmed.
- After each handoff, merge, tag or deployment, the orchestrator rereads Notion and verifies the evidence, including changes made elsewhere. Record each stage and remaining checks separately, say “CI not confirmed” when unavailable and read back each update.
- Move a Backlog Epic to In progress when work starts. Return dormant scope with only Backlog follow-ups to Backlog. Close only when all required items and the Epic's own acceptance criteria are met. Ask before reopening Done or Parked Epics.
