"""One task, a lost launch response and two possible outcomes. Entirely offline."""

from pathlib import Path
from tempfile import TemporaryDirectory
from typing import Any

from paperclip_bridge import IssueCommand, IssueRef, LaunchStatus, PaperclipBridge
from portal_router import FingerprintStore, PortalMessage, PortalRouter, ProjectRoute


class DemoBoard:
    """Single worker. The simulated board can tell us definitively whether it queued a run."""

    def __init__(self, *, queued_before_timeout: bool) -> None:
        self.queued_before_timeout = queued_before_timeout
        self.creates = 0
        self.starts = 0
        self.attempts = 0

    def request(
        self, method: str, path: str, *, body: dict[str, Any] | None = None
    ) -> dict[str, Any]:
        if method == "POST" and path == "/api/companies/demo/issues":
            self.creates += 1
            return {"id": "issue-1", "identifier": "DEMO-1"}
        if method != "POST" or path != "/api/agents/worker/wakeup":
            raise ValueError(f"Unexpected operation: {method} {path}")

        self.attempts += 1
        if self.attempts == 1:
            if self.queued_before_timeout:
                self.starts += 1
            raise TimeoutError("No launch acknowledgement")
        self.starts += 1
        return {}

    def started(self, issue: IssueRef) -> bool:
        if issue.id != "issue-1":
            raise ValueError("Cannot reconcile an unknown issue")
        return self.starts > 0


class DemoThread:
    def __init__(self) -> None:
        self.replies: list[tuple[str, str]] = []

    def post(self, destination: str, text: str) -> None:
        self.replies.append((destination, text))


def run(directory: Path, *, queued_before_timeout: bool) -> None:
    message = PortalMessage("msg-1", "task-1", "Show the published shift", True)
    store = FingerprintStore(directory / "seen.json")
    routes = {message.task_id: ProjectRoute("schedule", "example")}
    decision = PortalRouter(routes, store).decide(message, now=100)
    if not (decision.accepted and decision.fingerprint and decision.project and decision.clean_request):
        raise RuntimeError(decision.reason)

    command = IssueCommand(
        "Shift plan", decision.clean_request, decision.project, "worker", message.task_id, decision.fingerprint
    )
    board = DemoBoard(queued_before_timeout=queued_before_timeout)
    thread = DemoThread()
    bridge = PaperclipBridge(board, thread, "demo")

    def remember(issue: IssueRef) -> None:
        store.remember(
            command.fingerprint, message_id=message.message_id, issue_identifier=issue.identifier, now=101
        )

    result = bridge.dispatch(command, remember, starts_on_assignment=False)
    if result.launch != LaunchStatus.UNKNOWN:
        raise RuntimeError("The simulation expected a lost acknowledgement")

    replay = PortalRouter(routes, store).decide(message, now=102)
    if replay.reason != "duplicate_request":
        raise RuntimeError("Redelivery would create a second issue")

    # A timeout alone cannot justify a retry. The saved issue is still in this process.
    if board.started(result.issue):
        action = "already queued, wait"
    else:
        action = "not queued, wake existing worker"
        if bridge.wake_existing(result.issue) != LaunchStatus.ACKNOWLEDGED:
            raise RuntimeError("Stop and reconcile again")

    bridge.publish_agent_report(result.issue, "Shift ready for review", "in_review")
    if (board.creates, board.starts) != (1, 1) or len(thread.replies) != 1:
        raise RuntimeError("Expected one issue, one run and one report")
    if thread.replies[0][0] != message.task_id:
        raise RuntimeError("Report reached a different thread")
    print(f"{action} | issues={board.creates} runs={board.starts} replies=1 | awaiting human review")


if __name__ == "__main__":
    for queued in (True, False):
        with TemporaryDirectory() as work:
            run(Path(work), queued_before_timeout=queued)
