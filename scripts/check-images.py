"""Check real image uploads, retrieval, board isolation, and attachment cleanup."""
import json, urllib.request, urllib.error, uuid, struct, zlib, sys
base='http://work.localhost/api/'
created=[]
def call(path,method='GET',data=None,headers=None,expected=200,binary=False):
    req=urllib.request.Request(base+path,data=data,headers=headers or {},method=method)
    try:
        with urllib.request.urlopen(req) as r: status,body=r.status,r.read()
    except urllib.error.HTTPError as r: status,body=r.code,r.read()
    assert status==expected,(status,body[:500])
    return body if binary else json.loads(body)
def jsoncall(path,method,data,expected=200):return call(path,method,json.dumps(data).encode(),{'Content-Type':'application/json'},expected)
def create(kind):
    item=jsoncall('index.php?board=1','POST',{'type':kind,'title':'Image verification '+uuid.uuid4().hex[:8],'content':'Attachment verification','url':'https://example.com' if kind=='link' else None},201)['item'];created.append(item['id']);return item

def png(width=320,height=180):
    def chunk(kind,data):return struct.pack('>I',len(data))+kind+data+struct.pack('>I',zlib.crc32(kind+data)&0xffffffff)
    raw=b''.join(b'\0'+b''.join(bytes((30+x*120//width,80+y*120//height,110)) for x in range(width)) for y in range(height))
    return b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>2I5B',width,height,8,2,0,0,0))+chunk(b'IDAT',zlib.compress(raw))+chunk(b'IEND',b'')
image=png()
def upload(item,data=image,expected=201,board=1):
    boundary='Upload'+uuid.uuid4().hex
    body=(f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="verification.png"\r\nContent-Type: image/png\r\n\r\n').encode()+data+f'\r\n--{boundary}--\r\n'.encode()
    return call(f'attachments.php?board={board}&item={item}', 'POST',body,{'Content-Type':'multipart/form-data; boundary='+boundary},expected)
try:
    note=create('note');todo=create('todo');link=create('link')
    a=upload(note['id'])['attachment'];b=upload(todo['id'])['attachment']
    assert a['width']==320 and a['height']==180
    path=f"attachments.php?board=1&item={note['id']}&id={a['id']}"
    assert call(path,binary=True)==image
    all_items=call('index.php?board=1')['items'];saved=next(x for x in all_items if x['id']==note['id']);assert saved['attachments'][0]['id']==a['id']
    upload(note['id'],b'not an image',422)
    upload(link['id'],expected=422)
    upload(note['id'],expected=404,board=999999999)
    jsoncall(path,'DELETE',{})
    call(path,expected=404)
    jsoncall('index.php?board=1&id='+str(todo['id']),'DELETE',{})
    created.remove(todo['id'])
    call(f"attachments.php?board=1&item={todo['id']}&id={b['id']}",expected=404)
    if '--keep-preview' in sys.argv:
        preview=upload(note['id'])['attachment']
        open('/private/tmp/work-image-preview.json','w').write(json.dumps({'item':note['id'],'attachment':preview['id']}))
        open('/private/tmp/work-attachment-test.png','wb').write(image)
        created.remove(note['id'])
    print('PASS: images attach to notes and to-dos, persist, load byte-for-byte, reject invalid files and links, enforce board ownership, and delete correctly.')
finally:
    for item in created:jsoncall('index.php?board=1&id='+str(item),'DELETE',{})
    print('Temporary test cards removed (except requested browser preview fixture).')
