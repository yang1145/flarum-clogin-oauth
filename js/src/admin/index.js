import app from 'flarum/admin/app';

export { default as extend } from './extend';

app.initializers.add('yang1145-clogin-oauth', () => {
  // The settings themselves are registered declaratively in extend.js;
  // there is no imperative admin logic so far.
});
