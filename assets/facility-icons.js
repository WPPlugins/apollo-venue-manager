(function(){
function check(){
 document.querySelectorAll('.avm-facilities i.fa-solid').forEach(function(icon){
  if(icon.classList.contains('avm-fa-fallback')) return;
  var style=getComputedStyle(icon,'::before');
  var content=style.content;
  var font=style.fontFamily || getComputedStyle(icon).fontFamily;
  if(!content || content==='none' || content==='normal' || content==='""' || !/Font Awesome/i.test(font)){
   icon.classList.add('avm-fa-fallback');
  }
 });
}
if(document.readyState==='complete') check(); else window.addEventListener('load',check,{once:true});
})();