(function (wp) {
 const el = wp.element.createElement;
 const __ = wp.i18n.__;
 const domain = 'apollo-venue-manager';
 const types = [
  ['venue', __('Venue details', domain), 'location-alt'],
  ['map', __('Venue map', domain), 'location'],
  ['status', __('Venue opening status', domain), 'clock']
 ];
 types.forEach(function (type) {
  wp.blocks.registerBlockType('apollo-venue-manager/' + type[0], {
   apiVersion: 3, title: type[1], icon: type[2], category: 'widgets',
   attributes: Object.assign({venueId: {type: 'integer', default: 0}}, type[0] === 'venue' ? {layout:{type:'string',default:'default'},mapSide:{type:'string',default:'right'}} : {}),
   edit: function (props) {
    const [search, setSearch] = wp.element.useState('');
    const records = wp.data.useSelect(function (select) {
     return select('core').getEntityRecords('postType', 'apolvema_venue', {per_page: 20, status: 'publish', search: search, _fields: 'id,title'});
    }, [search]);
    const options = [{label: __('Select a venue', domain), value: '0'}];
    if (props.attributes.venueId && !(records || []).some(function (r) {return r.id === props.attributes.venueId;})) {
     options.push({label: __('Selected venue ID: ', domain) + props.attributes.venueId, value: String(props.attributes.venueId)});
    }
    (records || []).forEach(function (r) {
     options.push({label: (r.title && (r.title.raw || r.title.rendered)) || String(r.id), value: String(r.id)});
    });
    return el('div', wp.blockEditor.useBlockProps(), el(wp.components.Placeholder, {label: type[1]},
     el(wp.components.TextControl, {label: __('Search venues', domain), value: search, onChange: setSearch}),
     el(wp.components.SelectControl, {label: __('Published venue', domain), value: String(props.attributes.venueId), options: options, onChange: function (value) {props.setAttributes({venueId: Number(value)});}}),
     type[0] === 'venue' ? el(wp.components.SelectControl, {label:__('Layout',domain),value:props.attributes.layout,options:[{label:__('Default',domain),value:'default'},{label:__('Compact',domain),value:'four'}],onChange:function(value){props.setAttributes({layout:value});}}) : null,
     type[0] === 'venue' && props.attributes.layout !== 'default' ? el(wp.components.SelectControl,{label:__('Map position',domain),value:props.attributes.mapSide,options:[{label:__('Left',domain),value:'left'},{label:__('Right',domain),value:'right'}],onChange:function(value){props.setAttributes({mapSide:value});}}) : null,
     el('p', null, records === null ? __('Loading venues…', domain) : __('Venue content is rendered on the published page.', domain))
    ));
   },
   save: function () {return null;}
  });
 });
})(window.wp);
