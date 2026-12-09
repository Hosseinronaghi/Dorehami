/* One pending intent; an ambiguous transport failure retains its request ID. */
(() => {
  class ActionIntents {
    constructor(send, id = () => globalThis.crypto.randomUUID()) { this.send=send; this.id=id; this.pending=null; this.failed=new Map(); }
    run(path, body) {
      if(this.pending)return this.pending;
      const key=JSON.stringify([path,body]);
      const request=this.failed.get(key)||this.id();
      const promise=Promise.resolve().then(()=>this.send(path,{...body,request_id:request}));
      this.pending=promise.then(result=>{this.failed.delete(key);return result;},error=>{
        if(!error.status||error.status>=500)this.failed.set(key,request);else this.failed.delete(key);
        throw error;
      }).finally(()=>{this.pending=null;});
      return this.pending;
    }
  }
  globalThis.OPGActionIntents=ActionIntents;
})();
