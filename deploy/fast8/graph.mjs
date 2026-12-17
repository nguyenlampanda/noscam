import fs from 'node:fs'
import path from 'node:path'
import {createHash} from 'node:crypto'
import {createRequire} from 'node:module'
import assert from 'node:assert/strict'
const require = createRequire(path.resolve('noscam-frontend/package.json'))
const {parseSync} = await import('file://'+require.resolve('rolldown/utils'))
const postcss = require('postcss')
const [previous, next, out, official, fix] = process.argv.slice(2)
const hash = b => createHash('sha256').update(b).digest('hex')
function readManifest(file, pin) {
  const raw=fs.readFileSync(file)
  assert.equal(hash(raw),pin)
  return new Map(raw.toString().trim().split('\n').map(line=>[line.slice(66),line.slice(0,64)]))
}
const known=readManifest(official,'ac32fc0e078ed69b6d7a7006d2890f7a679fd647f10351ae5a5335083fde38ea')
for(const [k,v] of readManifest(fix,'3c72e970458711ec0f0e5758cb68e3e4292df122f7c83c451d5b54c3e94e6807')){
  if(k.startsWith('noscam-frontend/public/'))known.set(path.basename(k),v)
}
const read=(dir,name)=>fs.readFileSync(path.join(dir,name))
const normalize=s=>s.replace(/-[\w-]{8}\.(js|css)\b/g,'.$1')
function graph(dir,label) {
  const queue=new Set(['spa.html','service-worker.js','free-tools-ui-v7.js','free-tools-v7.css','seo-public.css'])
  const edges=[], sums=new Map(), runtime=[]
  for(const file of queue){
    assert.match(file,/^(?!.*\.\.)[A-Za-z0-9_][A-Za-z0-9_.\/-]*$/)
    const raw=read(file==='service-worker.js'?previous:dir,file), text=raw.toString(), sha=hash(raw)
    if (label==='production' || !(file.startsWith('assets/')|| file==='spa.html')) assert.equal(sha,known.get(file),file)
    sums.set(file,sha)
    const add=(ref,kind)=>{
      if (/^(?:data:|#)/.test(ref))return
      assert(!ref.includes(':'),ref)
      const name=ref.startsWith('/')?ref.slice(1):path.posix.join(path.dirname(file),ref)
      queue.add(name);edges.push([file,name,kind])
    }
    if(file.endsWith('.html')){
      for(const m of text.matchAll(/<(?:link|script|img)\b[^>]*?\b(?:href|src)="([^"]+)"/gi))add(m[1],'html')
    }else if(file.endsWith('.webmanifest')){
      for(const icon of JSON.parse(text).icons)add(icon.src,'manifest')
    }else if(file.endsWith('.js')){
      const {module,errors}=parseSync(file,text)
      assert.equal(errors.length,0,file)
      for(const item of [...module.staticImports,...module.staticExports])if(item.moduleRequest)add(item.moduleRequest.value,'static')
      for(const item of module.dynamicImports){
        const {start,end}=item.moduleRequest, expr=text.slice(start,end)
        if(expr==='e.module' && text.includes('Error loading route module') && /^assets\/index-/.test(file)){
          runtime.push([file,expr,'React Router runtime module']);continue
        }
        assert.match(expr,/^["'`][./\w-]+["'`]$/)
        add(expr.slice(1,-1),'dynamic')
      }
      for(const m of text.matchAll(/["'`](assets\/[\w.-]+\.(?:js|css))["'`]/g))add('/'+m[1],'vite')
      for(const m of text.matchAll(/["'`](\/[\w./-]+\.(?:js|html|css|png|webp|jpg|svg|woff2?|ico|webmanifest))["'`]/g))add(m[1],'public')
    }else if(file.endsWith('.css')){
      const tree=postcss.parse(text)
      tree.walkAtRules('import',r=>add(r.params.replace(/["']/g,''),'css-import'))
      tree.walkDecls(r=>{for(const m of r.value.matchAll(/url\(["']?([^"')]+)["']?\)/g))add(m[1],'css-url')})
    }
  }
  const chunks=new Map()
  for(const f of sums.keys())if(f.startsWith('assets/')){
    assert(!chunks.has(normalize(f)));chunks.set(normalize(f),f)
  }
  console.log(label,sums.size,'files',chunks.size,'chunks',edges.length,'edges',edges.filter(x=>x[2]==='dynamic').length,'lazy imports',runtime)
  assert.equal(runtime.length,1)
  fs.writeFileSync(path.join(out,label+'.json'),JSON.stringify({edges,runtime},null,2))
  return {chunks,sums,edges}
}
const a=graph(previous,'production'),b=graph(next,'candidate')
const save=(name,rows)=>fs.writeFileSync(path.join(out,name),[...rows.keys()].sort().map(k=>rows.get(k)+'  '+k+'\n').join(''))
const normEdges=g=>g.edges.map(e=>normalize(e.join(' '))).sort()
assert.deepEqual(normEdges(a),normEdges(b))
assert.equal(normalize(read(previous,'spa.html').toString()),normalize(read(next,'spa.html').toString()))
const diff=[]
for(const [key,old] of a.chunks){
  const fresh=b.chunks.get(key)
  const x=read(previous,old).toString(),y=read(next,fresh).toString()
  if(normalize(x)===normalize(y))continue
  diff.push(key)
  if(key==='assets/index.css'){
    const clean=y.replace('.mr-auto{margin-right:auto}','').replace('.\\[overflow-wrap\\:anywhere\\]{overflow-wrap:anywhere}','')
    assert.equal(hash(clean),hash(x))
  }
  if(key==='assets/AdminSeoPage.js')assert(y.includes('SEO Automation') && y.includes('Xem bản nháp'))
  if(key==='assets/index.js')assert(y.includes('/admin/seo/automation'))
}
assert.deepEqual(diff.sort(),['assets/AdminSeoPage.js','assets/index.css','assets/index.js'])
console.log('Changed after normalizing bundle names',diff)
for(const f of ['index.html','social-services/index.html','search/index.html','community/index.html','report/index.html','guide/index.html','about/index.html','alerts/index.html','mediators/index.html']){
  const text=read(previous,f)
  assert.equal(hash(text),known.get(f))
  for(const m of text.toString().matchAll(/(?:src|href)="\/(assets\/[^"]+)"/g))assert(a.sums.has(m[1]),m[1])
  a.sums.set(f,known.get(f))
}
save('baseline.sha256',a.sums)
save('candidate.sha256',b.sums)
