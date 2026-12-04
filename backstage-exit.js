document.querySelector('#backstage-exit')?.addEventListener('submit',async event=>{
  event.preventDefault();
  const response=await fetch('/api/backstage/logout',{method:'POST'});
  if(response.ok)location.replace('/backstage.html');
});
