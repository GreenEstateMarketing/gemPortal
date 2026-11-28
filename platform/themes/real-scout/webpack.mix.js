let mix = require('laravel-mix');

const path = require('path');
let directory = path.basename(path.resolve(__dirname));

const source = 'platform/themes/' + directory;
const dist = 'public/themes/' + directory;

mix.js(source + '/assets/js/components.js', dist + '/js').vue({ version: 2 });

// style.scss is intentionally NOT built here any more. public/css/style.css
// has been maintained by hand for a long time (~95KB, ~700 selectors that
// don't exist in assets/sass), so compiling the stale Sass and copying it
// over would wipe most of the site's styling. (The step used to fail on
// url(../images/banner-du-an.jpg) - which is what kept that from happening -
// and embedded the failure into js/components.js.) Edit public/css/style.css
// directly, keeping the served copy in public/themes/real-scout/css in sync.
mix
    .sass(source + '/assets/sass/rtl-style.scss', dist + '/css')

    .js(source + '/assets/js/app.js', dist + '/js')
    .js(source + '/assets/js/wishlist.js', dist + '/js')

    .copyDirectory(dist + '/css/rtl-style.css', source + '/public/css')
    .copyDirectory(dist + '/js', source + '/public/js');
