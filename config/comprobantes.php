<?php

return [
    /*
    | La emisión electrónica permanece intencionalmente desactivada.
    | En una integración futura, un adaptador real reemplazará al emisor nulo
    | después de validar credenciales, certificados, series y contingencias.
    */
    'electronicos' => [
        'habilitado' => false,
        'driver' => 'none',
    ],
];
