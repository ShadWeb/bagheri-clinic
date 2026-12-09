// Worker secrets: UPSTREAM_API_KEY, CLINIC_SHARED_SECRET.
// Worker variable: UPSTREAM_BASE_URL, e.g. https://provider.example/v1
export default {
  async fetch(request, env) {
    if(new URL(request.url).pathname !== '/v1/chat/completions')return new Response('Not found',{status:404});
    if(request.method !== 'POST')return new Response('Method not allowed',{status:405,headers:{Allow:'POST'}});
    if(!env.CLINIC_SHARED_SECRET || request.headers.get('X-Clinic-Proxy-Secret') !== env.CLINIC_SHARED_SECRET)return new Response('Unauthorized',{status:401});
    if(!env.UPSTREAM_API_KEY || !env.UPSTREAM_BASE_URL)return new Response('Unavailable',{status:503});
    const raw=await request.text();
    if(new TextEncoder().encode(raw).byteLength>65536)return new Response('Too large',{status:413});
    const url=env.UPSTREAM_BASE_URL.replace(/\/$/,'')+'/chat/completions';
    if(!url.startsWith('https://'))return new Response('Unavailable',{status:503});
    try{
      const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json',Authorization:'Bearer '+env.UPSTREAM_API_KEY},body:raw,redirect:'error',signal:AbortSignal.timeout(22000)});
      if(!response.ok)return new Response(JSON.stringify({error:'Upstream unavailable'}),{status:502,headers:{'Content-Type':'application/json','Cache-Control':'no-store'}});
      return new Response(await response.text(),{status:200,headers:{'Content-Type':'application/json','Cache-Control':'no-store'}});
    }catch{return new Response(JSON.stringify({error:'Upstream timeout'}),{status:504,headers:{'Content-Type':'application/json','Cache-Control':'no-store'}});}
  }
};
