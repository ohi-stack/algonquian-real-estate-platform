import http.client,urllib.parse,re,json
from http.cookies import SimpleCookie
cookies={}
from html.parser import HTMLParser
class RequestFields(HTMLParser):
 def __init__(self): super().__init__(); self.in_form=False; self.fields={}
 def handle_starttag(self,tag,attrs):
  a=dict(attrs)
  if tag=="form": self.in_form="algq-cwf-request-form" in a.get("class","")
  if self.in_form and tag=="input" and a.get("type")=="hidden": self.fields[a["name"]]=a.get("value","")
 def handle_endtag(self,tag):
  if tag=="form": self.in_form=False
HOST='127.0.0.1';PORT=9488
passed=[]
def req(path,method='GET',data=None):
 c=http.client.HTTPConnection(HOST,PORT,timeout=25);body=urllib.parse.urlencode(data) if data else None
 h={'Content-Type':'application/x-www-form-urlencoded'} if data else {}
 if cookies: h['Cookie']='; '.join(k+'='+v for k,v in cookies.items())
 c.request(method,path,body,h);r=c.getresponse();
 for k,v in r.getheaders():
  if k.lower()=='set-cookie':
   sc=SimpleCookie();sc.load(v);cookies.update({name:m.value for name,m in sc.items()})
 result=(r.status,dict((k.lower(),v) for k,v in r.getheaders()),r.read().decode(errors='replace'));c.close(); print('HTTP', method,urllib.parse.urlsplit(path).path,result[0],len(result[2]),flush=True);return result
def ok(test,desc):
 if not test: raise AssertionError(desc)
 passed.append(desc);print('PASS:',desc,flush=True)
def pathof(url):
 u=urllib.parse.urlsplit(url); assert not u.netloc or u.netloc==f'{HOST}:{PORT}',u.netloc;return u.path+('?' + u.query if u.query else '')
r=req('/deal-intake-form/');
if r[0]==302 and r[1].get('location')=='/deal-intake-form/': r=req('/deal-intake-form/')
ok(r[0]==302 and pathof(r[1]['location']).startswith('/submit-a-property/'),'legacy Deal Intake redirects to native route')
r=req('/submit-a-property/');ok(r[0]==200 and 'algq_di_submit_public' in r[2],'native seller intake form actually renders')
r=req('/investors/buyer-login/');ok(r[0]==200 and 'wp-login.php' in r[2] and 'name="pwd"' in r[2],'native buyer login actually renders')
r=req('/buyers-register/');ok(r[0]==200 and 'algq_buyer_register' in r[2],'native buyer registration actually renders')
r=req('/client-portal/');ok(r[0] in (302,303) and 'wp-login.php' in r[1].get('location','') and 'noindex' in r[1].get('x-robots-tag',''),'anonymous client portal redirects to login and noindex')
r=req('/services/');ok(r[0]==200 and 'href="http://127.0.0.1:9488/property-services/property-service-request/"' in r[2] and 'href="#service-request"' not in r[2],'services primary CTA repaired')
r=req('/property-stewardship-services/');ok(r[0]==200 and 'Request property support' in r[2] and '<h1>Senior Property Assistance</h1>' not in r[2],'wrong stewardship route repaired')
r=req('/property-services/property-service-request/');ok(r[0]==200 and 'algq-cwf-request-form' in r[2] and 'no-cache' in r[1].get('cache-control',''),'customer request form renders with cache prevention')
parser=RequestFields();parser.feed(r[2]);fields=dict(parser.fields)
assert fields.get('token') and fields.get('nonce'), 'request fields missing'
fields.update(name='Synthetic Test Visitor',email='http-test@example.test',phone='',address='101 Synthetic Fixture Road',city='Old Lyme',service='exterior',timing='Flexible',concerns='Synthetic staging test only',consent='1',website='')
bad=dict(fields,nonce='notvalid')
r=req('/wp-admin/admin-post.php','POST',bad);ok(r[0]==303 and 'are_request=retry' in r[1]['location'],'bad nonce denied at actual HTTP entry point')
r=req('/wp-admin/admin-post.php','POST',fields);ok(r[0]==303 and 'are_request=received' in r[1]['location'],'anonymous valid POST gets receipt')
receipt=pathof(r[1]['location'])
r=req(receipt);ok(r[0]==200 and 'Your inquiry was received' in r[2],'receipt confirmation actually renders')
r=req('/wp-admin/admin-post.php','POST',fields);ok(r[0]==303 and pathof(r[1]['location'])==receipt,'HTTP replay resolves same receipt')
r=req('/wp-json/wp/v2/algq_service_request');ok(r[0] in (403,404),'anonymous REST request record listing denied')
print('HTTP acceptance passed',len(passed))
