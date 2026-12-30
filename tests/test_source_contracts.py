"""Kiểm tra tĩnh cấu trúc route và chính sách; không thay kiểm thử HTTP thực tế."""
import re, unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
WEB=ROOT/'web_pos'
class RouteContracts(unittest.TestCase):
    def test_actions_exist(self):
        policy=(WEB/'app/Core/AccessPolicy.php').read_text(encoding='utf-8')
        found=0
        for controller,actions in re.findall(r"\['([A-Za-z]+)',[^\n]*?'(?:GET|POST|GET POST)','([^']+)'\]",policy):
            src=(WEB/'app/Controllers'/f'{controller}Controller.php').read_text(encoding='utf-8')
            for action in actions.split():
                found+=1
                self.assertRegex(src,rf'public\s+function\s+{action}\s*\(')
        self.assertGreater(found,50)
    def test_deny_by_default(self):
        src=(WEB/'app/Core/App.php').read_text(encoding='utf-8')
        self.assertIn('AccessPolicy::routes()',src)
        self.assertIn('hash_equals',src)
        self.assertIn('http_response_code($code)',src)
    def test_reservation_scope(self):
        src=(WEB/'app/Controllers/OrderController.php').read_text(encoding='utf-8')
        self.assertIn("UPDATE reservations SET status = 'completed' WHERE id = ? AND branch_id=? AND table_id=?",src)
    def test_sensitive_config_not_tracked_pattern(self):
        s=(ROOT/'.gitignore').read_text(encoding='utf-8')
        self.assertIn('web_pos/config/local.php',s)
        self.assertIn('ai_module/.env',s)
        self.assertIn('database/*.sql',s)
    def test_schema_has_no_customer_or_user_rows(self):
        s=(ROOT/'database/schema.sql').read_text(encoding='utf-8')
        self.assertNotIn('INSERT INTO',s)
        self.assertIn('CREATE TABLE `users`',s)
