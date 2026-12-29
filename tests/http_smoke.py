"""Kiểm tra HTTP không làm thay đổi nghiệp vụ. Tự cung cấp tài khoản demo qua biến môi trường."""
import os,re,urllib.request,urllib.parse,urllib.error,http.cookiejar,unittest
BASE=os.getenv('POS_BASE_URL','').rstrip('/')
USER=os.getenv('POS_TEST_USER','')
PASSWORD=os.getenv('POS_TEST_PASSWORD','')
ROLE=os.getenv('POS_TEST_ROLE','cashier')
@unittest.skipUnless(BASE and USER and PASSWORD, 'Cần POS_BASE_URL, POS_TEST_USER, POS_TEST_PASSWORD')
class HttpSmoke(unittest.TestCase):
    def setUp(self):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        with self.opener.open(BASE+'/auth/login',timeout=15) as r: html=r.read().decode()
        token=re.search(r'name="_csrf" value="([^"]+)"',html).group(1)
        data=urllib.parse.urlencode({'username':USER,'password':PASSWORD,'_csrf':token}).encode()
        with self.opener.open(BASE+'/auth/login',data=data,timeout=15) as r:
            self.assertNotIn('/auth/login',r.url,'Đăng nhập thất bại')
    def status(self,path,method='GET'):
        request=urllib.request.Request(BASE+path,data=b'' if method=='POST' else None,method=method,headers={'Accept':'application/json'})
        try:
            with self.opener.open(request,timeout=15) as r:return r.status
        except urllib.error.HTTPError as e:return e.code
    def test_private_method(self): self.assertEqual(self.status('/pos/model'),404)
    def test_get_delete_denied(self): self.assertEqual(self.status('/product/delete?id=0'),405)
    def test_missing_csrf(self): self.assertEqual(self.status('/order/getReservations','POST'),405)
    def test_mutation_without_token(self): self.assertEqual(self.status('/order/createReservation','POST'),403)
    def test_restricted_ai(self):
        if ROLE in ('lead','cashier'):self.assertEqual(self.status('/ai/forecast'),403)
        else:self.assertEqual(self.status('/ai/forecast'),200)
    def test_restricted_branch_switch(self): self.assertEqual(self.status('/staff/switchBranch','POST'),403)
if __name__=='__main__':unittest.main(verbosity=2)
