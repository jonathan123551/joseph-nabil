<?php $html = file_get_contents('https://joseph-nabil-production.up.railway.app/shows'); echo strpos($html, 'data-pt-smooth-anchor') !== false ? 'DEPLOYED' : 'NOT DEPLOYED';
