"""Tests for the plan-vs-change check in trace_check.py (run: python -m unittest discover -s <this folder>)."""
import shutil, subprocess, sys, tempfile, unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
import trace_check as tc  # noqa: E402

PLAN = """\
# Plan: FE-004 Place a bid

**Item:** FE-004

## Files

| Action | Path | Why | Scenarios |
|---|---|---|---|
| create | `src/Bids/PlaceBid.cs` | The command that places a bid | SC-1, SC-2 |
| change | src\\Bids\\BidList.cs | Show the new bid | SC-2 |
| delete | src/Old/Legacy.cs | Replaced by PlaceBid | |
| Create | docs/design/FE-004.md | The plan itself | |
"""


def git(cwd, *args):
    subprocess.run(["git", "-c", "user.name=t", "-c", "user.email=t@t", *args], cwd=cwd, check=True,
                   capture_output=True, text=True)


class ParsePlanTests(unittest.TestCase):
    def test_reads_item_and_rows(self):
        plan = tc.parse_plan(PLAN)
        self.assertEqual(plan["item"], "FE-004")
        paths = [r["path"] for r in plan["files"]]
        # backticks stripped, backslashes turned into slashes
        self.assertEqual(paths, ["src/Bids/PlaceBid.cs", "src/Bids/BidList.cs", "src/Old/Legacy.cs",
                                 "docs/design/FE-004.md"])
        self.assertEqual(plan["files"][0]["scenarios"], ["SC-1", "SC-2"])
        self.assertEqual(plan["files"][2]["scenarios"], [])

    def test_action_is_lowercased_and_bad_action_flagged(self):
        plan = tc.parse_plan(PLAN + "| rename | a.cs | x | |\n")
        self.assertEqual(plan["files"][3]["action"], "create")
        self.assertEqual(plan["bad_actions"], ["a.cs"])

    def test_no_table_means_no_files(self):
        self.assertEqual(tc.parse_plan("# Plan\n\nnothing here\n")["files"], [])


class PlanFindingsTests(unittest.TestCase):
    spec = {"FE-004": ["SC-1", "SC-2", "SC-3"], "FE-005": ["SC-9"]}

    def checks(self, changed, plan_text=PLAN, plan_path="docs/design/FE-004.md"):
        plan = tc.parse_plan(plan_text)
        f = tc.plan_findings(plan, set(changed), self.spec, plan_path, exempt=("spine-verify-report/",))
        return {(x["check"], x["ref"]) for x in f}, f

    def test_unplanned_and_untouched(self):
        got, f = self.checks(["src/Bids/PlaceBid.cs", "src/Other/Surprise.cs"])
        self.assertIn(("unplanned-change", "src/Other/Surprise.cs"), got)
        self.assertIn(("planned-untouched", "src/Bids/BidList.cs"), got)
        self.assertIn(("planned-untouched", "src/Old/Legacy.cs"), got)
        self.assertNotIn(("planned-untouched", "src/Bids/PlaceBid.cs"), got)
        self.assertTrue(all(x["severity"] == "warn" for x in f))

    def test_exempt_paths_and_the_plan_itself_are_not_unplanned(self):
        got, _ = self.checks(["spine-verify-report/report.md", "docs/design/FE-004.md"])
        self.assertFalse([c for c in got if c[0] == "unplanned-change"])

    def test_unknown_scenario_and_scenario_missing_from_plan(self):
        text = PLAN.replace("SC-1, SC-2", "SC-1, SC-77")
        got, _ = self.checks([], plan_text=text)
        self.assertIn(("plan-unknown-scenario", "SC-77"), got)
        self.assertIn(("scenario-not-in-plan", "SC-3"), got)
        # another feature's scenario is not this plan's business
        self.assertNotIn(("scenario-not-in-plan", "SC-9"), got)

    def test_diff_checks_skipped_when_changed_is_none(self):
        plan = tc.parse_plan(PLAN)
        f = tc.plan_findings(plan, None, self.spec, "docs/design/FE-004.md")
        self.assertFalse([x for x in f if x["check"] in ("unplanned-change", "planned-untouched")])

    def test_empty_plan_is_a_finding(self):
        plan = tc.parse_plan("# Plan\n")
        f = tc.plan_findings(plan, set(), self.spec, "docs/design/FE-004.md")
        self.assertIn("plan-no-files", {x["check"] for x in f})


class ChangedFilesTests(unittest.TestCase):
    def setUp(self):
        self.d = Path(tempfile.mkdtemp())
        git(self.d, "init", "-q")
        git(self.d, "symbolic-ref", "HEAD", "refs/heads/main")
        (self.d / "a.txt").write_text("1")
        (self.d / "gone.txt").write_text("1")
        git(self.d, "add", "-A")
        git(self.d, "commit", "-q", "-m", "base")
        git(self.d, "checkout", "-q", "-b", "work")

    def tearDown(self):
        shutil.rmtree(self.d, ignore_errors=True)

    def test_committed_modified_deleted_and_untracked_since_the_fork_point(self):
        (self.d / "committed.txt").write_text("x")
        git(self.d, "add", "-A")
        git(self.d, "commit", "-q", "-m", "work")
        (self.d / "a.txt").write_text("2")          # modified, not committed
        (self.d / "gone.txt").unlink()               # deleted, not committed
        (self.d / "new.txt").write_text("n")         # untracked
        got = tc.changed_files("main", self.d)
        self.assertEqual(got, {"committed.txt", "a.txt", "gone.txt", "new.txt"})

    def test_main_moving_on_does_not_count_as_our_change(self):
        git(self.d, "checkout", "-q", "main")
        (self.d / "main-only.txt").write_text("m")
        git(self.d, "add", "-A")
        git(self.d, "commit", "-q", "-m", "main moves")
        git(self.d, "checkout", "-q", "work")
        (self.d / "mine.txt").write_text("x")
        self.assertEqual(tc.changed_files("main", self.d), {"mine.txt"})

    def test_unknown_base_returns_none(self):
        self.assertIsNone(tc.changed_files("no-such-ref", self.d))


if __name__ == "__main__":
    unittest.main()
