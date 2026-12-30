"""Offline contract tests. No account, agent process or network is involved."""

import sys
import unittest
from pathlib import Path
from tempfile import TemporaryDirectory
from unittest.mock import Mock, call

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "code"))
from paperclip_bridge import IssueCommand, IssueCreatedButNotRecorded, LaunchStatus, PaperclipBridge
from portal_router import FingerprintStore, PortalMessage, PortalRouter, ProjectRoute


class DispatchTest(unittest.TestCase):
    def setUp(self):
        self.transport = Mock()
        self.bridge = PaperclipBridge(self.transport, Mock(), "demo")
        self.command = IssueCommand("Check totals", "Compare two carts", "shop", "agent", "thread", "fp")
        self.created = {"id": "issue-a", "identifier": "DEMO-1"}

    def test_persistence_failure_stops_before_wakeup(self):
        self.transport.request.return_value = self.created
        with self.assertRaises(IssueCreatedButNotRecorded) as caught:
            self.bridge.dispatch(
                self.command, Mock(side_effect=OSError("storage unavailable")), starts_on_assignment=False
            )
        self.assertEqual("issue-a", caught.exception.issue.id)
        self.transport.request.assert_called_once()

    def test_wakeup_failure_reuses_the_recorded_issue(self):
        self.transport.request.side_effect = [self.created, OSError("timeout"), {}]
        saved = []
        result = self.bridge.dispatch(self.command, saved.append, starts_on_assignment=False)
        self.assertEqual(LaunchStatus.UNKNOWN, result.launch)
        self.assertEqual([result.issue], saved)
        # The simulated board has confirmed that the first request never started.
        self.assertEqual(LaunchStatus.ACKNOWLEDGED, self.bridge.wake_existing(saved[0]))
        wake = call("POST", "/api/agents/agent/wakeup", body={})
        self.assertEqual([wake, wake], self.transport.request.call_args_list[1:])

    def test_assignment_can_be_the_only_trigger(self):
        self.transport.request.return_value = self.created
        saved = []
        result = self.bridge.dispatch(self.command, saved.append, starts_on_assignment=True)
        self.assertEqual(LaunchStatus.ON_ASSIGNMENT, result.launch)
        self.assertEqual([result.issue], saved)
        self.transport.request.assert_called_once()

    def test_timeout_on_create_does_not_trigger_a_second_create(self):
        remember = Mock()
        self.transport.request.side_effect = TimeoutError()
        with self.assertRaises(TimeoutError):
            self.bridge.dispatch(self.command, remember, starts_on_assignment=False)
        self.transport.request.assert_called_once()
        remember.assert_not_called()

    def test_duplicate_after_successful_recording_is_not_routed(self):
        with TemporaryDirectory() as root:
            store = FingerprintStore(Path(root) / "seen.json")
            router = PortalRouter({"ticket": ProjectRoute("shop", "demo")}, store)
            message = PortalMessage("msg", "ticket", "Check totals", True)
            first = router.decide(message, now=100)
            self.assertTrue(first.accepted)
            store.remember(first.fingerprint, message_id="msg", issue_identifier="DEMO-1", now=101)
            self.assertEqual("duplicate_request", router.decide(message, now=102).reason)
            later = PortalMessage("another-msg", "ticket", message.text, True)
            self.assertTrue(router.decide(later, now=103).accepted)

    def test_missing_identity_cannot_share_a_replay_key(self):
        with TemporaryDirectory() as root:
            router = PortalRouter({"ticket": ProjectRoute("shop", "demo")}, FingerprintStore(Path(root) / "s"))
            decision = router.decide(PortalMessage(" ", "ticket", "Review", True))
            self.assertEqual("missing_message_identity", decision.reason)


if __name__ == "__main__":
    unittest.main()
