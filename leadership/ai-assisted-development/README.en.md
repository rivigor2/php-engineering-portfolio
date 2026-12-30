# AI-assisted development and testing

[Portfolio](../../README.en.md) · [Русский](README.md)

I defined how developers delegate work to agents, record progress and verify changes. We started with a shift scheduling pilot. Later my team and I connected work chat to Paperclip for assignment and tracking.

## What we tested in the pilot

Supervisors prepare schedules and employees see their shifts. Colleagues provided requirements and a prototype. I designed and implemented the pilot with AI on staging. After a review I separated draft changes from publication so employees would not mistake tentative assignments for final ones.

- **Automated checks.** We ran two sets of scripts on staging to check access to screens and interface elements for different roles.
- **Manual acceptance.** I gave reviewers a two-account scenario. A supervisor saves a draft and publishes the schedule. An employee opens their schedule and checks the assignment.
- **Outcome.** One reviewer confirmed the changes for one role. The experiment ended on staging. Full manual acceptance across both roles and a production release were not established.

## How we assigned and reviewed work

I defined handoff and estimation rules. We tracked completed steps, Git changes and pending checks. When a developer owned application template creation, I restricted the agent to read-only analysis. The developer demonstrated the result and supplied documentation.

Later, requests from chat became Paperclip tasks. Agents received project context and worked on staging. Developers reviewed code and requesters received reports in their original discussions. After a delivery problem, we verified the reply on a follow-up request. A separate check showed the same task resuming after human clarification.

## What the public examples test

I prepared these independent simulations with Codex and fictional data. They do not connect to production systems.

- **Lost launch response.** The [router](code/portal_router.py) and [bridge](code/paperclip_bridge.py) decide whether a retry is necessary. [Python tests](tests/test_dispatch.py) cover duplicate deliveries, persistence failures and timeouts.
- **Incomplete plan.** The [PHP validator](code/session_gate.php) compares the summary with individual steps. In the [sample plan](example-run/) one step still awaits human input.
- **Edited report.** The [review policy](code/DeliveryReview.php) matches the run, thread and message revision. [PHPUnit tests](tests/DeliveryReviewTest.php) reject stale approvals.

<details>
<summary>Run locally and understand the limits</summary>

From the repository root with Python 3.11+ and PHP 8.2+.

~~~sh
python -B leadership/ai-assisted-development/code/dispatch_demo.py
python -B leadership/ai-assisted-development/tests/test_dispatch.py
php leadership/ai-assisted-development/code/session_gate.php leadership/ai-assisted-development/example-run/06-implementation-plan.md
~~~

The [demo](code/dispatch_demo.py) covers two cases. The queue receives the request but the reply is lost, or the request fails before it reaches the queue. Both end with `issues=1 runs=1 replies=1`. If assignment already queues a run, the bridge skips a separate wakeup. The simulation has one poller, an in-memory reference and a definitive queue status. Real deployments need durable storage and reconciliation before retrying an ambiguous result.

Python and PHP run separately. [Setup and test suite](../../VERIFY.md#english).

</details>
