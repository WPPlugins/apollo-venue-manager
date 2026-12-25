(() => {
'use strict';
const __ = wp.i18n.__;
document.addEventListener('click', e => {
 const button = e.target.closest('.avm-marker-select,.avm-marker-clear,.avm-marker-inherit');
 if (!button) return;
 const field = button.closest('.avm-marker-media');
 const input = field.querySelector('input');
 const image = field.querySelector('img');
 const state = field.querySelector('.avm-marker-state');
 const set = (id,url,label) => { input.value=id; image.hidden=!url; if(url) image.src=url; else image.removeAttribute('src'); state.textContent=label; };
 if(button.classList.contains('avm-marker-clear')) return set(0,'',__('Standard marker','apollo-venue-manager'));
 if(button.classList.contains('avm-marker-inherit')) return set(-1,'',__('Inherited','apollo-venue-manager'));
 const frame=wp.media({title:__('Select marker image','apollo-venue-manager'),library:{type:'image'},multiple:false});
 frame.on('select',()=>{const a=frame.state().get('selection').first().toJSON();if(!['image/png','image/jpeg','image/webp','image/gif'].includes(a.mime)) return;set(a.id,a.sizes?.thumbnail?.url||a.url,__('Custom image','apollo-venue-manager'));});
 frame.open();
});
})();