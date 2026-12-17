"""Local SMTP protocol fixture; no mail reaches an external server or recipient."""
import base64
from email import policy
from email.parser import BytesParser
import json
import os
from pathlib import Path
import socketserver
import subprocess
import threading

assert os.environ.get('APP_ENV')=='test'
checks=0

class Handler(socketserver.StreamRequestHandler):
    def handle(self):
        self.connection.settimeout(2)
        def send(value): self.wfile.write(value.encode()); self.wfile.flush()
        try:
            send('220 loopback.example ESMTP\r\n')
            auth=0
            while True:
                line=self.rfile.readline()
                if not line: break
                text=line.decode().rstrip('\r\n')
                self.server.commands.append(text)
                if auth==1:
                    assert base64.b64decode(text).decode()=='fixture-user'
                    auth=2; send('334 UGFzc3dvcmQ6\r\n')
                elif auth==2:
                    assert base64.b64decode(text).decode()=='fixture-password'
                    auth=0
                    send('535 Authentication failed\r\n' if self.server.mode=='auth_reject' else '235 Authenticated\r\n')
                elif text.startswith('EHLO '): send('250-loopback.example\r\n250 AUTH LOGIN\r\n')
                elif text=='AUTH LOGIN': auth=1; send('334 VXNlcm5hbWU6\r\n')
                elif text.startswith('MAIL FROM:'): send('250 Sender accepted\r\n')
                elif text.startswith('RCPT TO:'): send('550 Recipient rejected\r\n' if self.server.mode=='recipient_reject' else '250 Recipient accepted\r\n')
                elif text=='DATA':
                    send('354 Continue\r\n')
                    content=b''
                    while True:
                        chunk=self.rfile.readline()
                        if not chunk or chunk==b'.\r\n': break
                        content+=chunk[1:] if chunk.startswith(b'..') else chunk
                    self.server.messages.append(content)
                    send('550 Message rejected\r\n' if self.server.mode=='data_reject' else '250 Queued\r\n')
                elif text=='QUIT': send('221 Goodbye\r\n'); break
                else: send('500 Unexpected command\r\n')
        except (TimeoutError,ConnectionError,BrokenPipeError): pass

class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address=True
    daemon_threads=True

def probe(mode='success', **extra):
    with Server(('127.0.0.1',0),Handler) as server:
        server.mode=mode; server.commands=[]; server.messages=[]
        thread=threading.Thread(target=server.serve_forever,daemon=True); thread.start()
        settings={'smtp_host':'127.0.0.1','smtp_port':server.server_address[1],'smtp_user':'fixture-user','smtp_pass':'fixture-password','smtp_secure':'none','from_email':'sender@example.test','from_name':'Local fixture'}
        settings.update(extra.pop('settings',{}))
        result=subprocess.run([os.environ['BOOKME_PHP_BINARY'],str(Path(__file__).with_name('mailer-probe.php'))],input=json.dumps({'settings':settings,**extra}),text=True,capture_output=True,timeout=5,check=True)
        server.shutdown(); thread.join()
        return json.loads(result.stdout),server.commands,server.messages

def check(name, ok):
    global checks
    assert ok,name
    checks+=1
    print('PASS '+name)

result,commands,messages=probe(subject='Unicode subject ₹',html='<p>Unicode body ₹</p>')
check('SMTP authentication and delivery complete without hanging',result.get('success') and len(messages)==1)
parsed=BytesParser(policy=policy.default).parsebytes(messages[0])
check('SMTP includes real subject and recipient headers',str(parsed['Subject'])=='Unicode subject ₹' and str(parsed['To'])=='recipient@example.test')
check('MIME preserves Unicode HTML and leading-dot plain text',parsed.get_body(preferencelist=('html',)).get_content().strip()=='<p>Unicode body ₹</p>' and '.Leading dot' in parsed.get_body(preferencelist=('plain',)).get_content())
for mode in ['auth_reject','recipient_reject','data_reject']:
    result,commands,messages=probe(mode)
    check('SMTP '+mode+' reports failure',not result.get('success'))
    if mode!='data_reject': check('SMTP '+mode+' sends no message data',not messages and 'DATA' not in commands)
result,commands,messages=probe(settings={'smtp_secure':'tls'})
check('rejected STARTTLS cannot send credentials or message data',not result.get('success') and 'AUTH LOGIN' not in commands and not messages)
for name,values in [('subject',{'subject':'Header\r\nBcc: attacker@example.test'}),('sender',{'settings':{'from_name':'Name\r\nBcc: attacker@example.test'}}),('recipient',{'to':'good@example.test\r\nRCPT TO:<other@example.test>'})]:
    result,commands,messages=probe(**values)
    check('SMTP '+name+' injection rejected before connection',not result.get('success') and not commands)
print(f'PASS {checks} local SMTP protocol/header checks')
