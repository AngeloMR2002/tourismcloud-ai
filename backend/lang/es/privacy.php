<?php

return [
    'page_title' => 'Política de privacidad',
    'kicker' => 'Privacidad',
    'title' => 'Política de privacidad',
    'updated' => 'Última actualización: 19 de diciembre de 2026',
    'intro' => 'Esta política explica qué datos personales recoge TourismCloud AI cuando usas la plataforma, para qué los usa y qué derechos tienes sobre ellos.',
    'link' => 'Política de privacidad',

    'controller_title' => 'Responsable',
    'controller_text' => 'El responsable del tratamiento de tus datos es TourismCloud AI.',
    'contact' => 'Para cualquier consulta sobre tus datos, escríbenos a :email.',

    'collected_title' => 'Datos que recogemos',
    'collected_items' => [
        'Datos de tu cuenta: nombre, apellido, correo electrónico y contraseña, que se guarda cifrada.',
        'Si inicias sesión con Google: solo tu nombre, tu correo electrónico y el identificador de tu cuenta de Google. No accedemos a tus contactos, archivos ni a ningún otro dato de tu cuenta de Google.',
        'Datos de uso: los itinerarios, preferencias de viaje, favoritos y valoraciones que registras y, si eres operador o proveedor, el contenido que publicas para tu empresa.',
        'Datos técnicos: la dirección IP y los datos de cada petición en los registros del servidor.',
    ],
    'cookies_text' => 'Usamos solo cookies necesarias: la de sesión, la de protección contra peticiones falsificadas (XSRF), la del idioma elegido y, si mantienes la sesión iniciada, la que te recuerda. No usamos cookies de publicidad ni de analítica.',

    'use_title' => 'Para qué usamos tus datos',
    'use_items' => [
        'Identificarte e iniciar tu sesión.',
        'Prestar las funciones de la plataforma: catálogo, itinerarios, recomendaciones y propuestas de itinerario generadas con inteligencia artificial.',
        'Enviarte los correos del servicio, como la recuperación de la contraseña y los avisos del calendario de viajes.',
        'Mantener la seguridad del servicio: limitar los intentos de acceso y detectar errores y abusos.',
    ],
    'use_no_sale' => 'No vendemos tus datos ni los usamos con fines publicitarios.',

    'google_title' => 'Datos recibidos de Google',
    'google_text' => 'El uso que TourismCloud AI hace de la información recibida de las API de Google se ajusta a la :policy, incluidos los requisitos de uso limitado. Solo usamos tu nombre, tu correo y tu identificador de Google para crear tu cuenta e iniciar sesión. No los transferimos a terceros, salvo a los proveedores de infraestructura indicados en esta política para operar el servicio, ni los usamos con fines publicitarios.',
    'google_policy' => 'Política de datos de usuario de los servicios de API de Google',

    'processors_title' => 'Proveedores que tratan datos por nuestra cuenta',
    'processors_items' => [
        'Google Cloud (Estados Unidos): aloja la aplicación, las bases de datos, los archivos y los registros.',
        'Google Maps: los mapas se cargan en tu navegador directamente desde Google, que recibe tu dirección IP.',
        'Google Gemini y OpenAI: generan las propuestas de itinerario. Solo reciben las preferencias del viaje y datos del catálogo, nunca tu nombre ni tu correo.',
        'Gmail: envía los correos del servicio.',
        'Mercado Pago: procesa el pago de las suscripciones a los planes. Recibe el correo de pago que indicas, el plan y el monto; los datos de tu tarjeta los ingresas directamente en Mercado Pago y no pasan por TourismCloud AI.',
        'Amazon Web Services (Estados Unidos): puede alojar el servicio de inteligencia artificial, con los mismos datos que reciben Gemini y OpenAI.',
    ],
    'processors_transfer' => 'Estos proveedores pueden tratar los datos fuera del Perú, siempre para prestar el servicio.',

    'retention_title' => 'Cuánto tiempo conservamos tus datos',
    'retention_items' => [
        'Los datos de tu cuenta y de uso, mientras la cuenta exista o hasta que solicites su eliminación.',
        'La sesión, hasta 2 horas sin actividad, salvo que elijas mantenerla iniciada.',
        'Los registros técnicos, hasta 30 días.',
        'Las copias de seguridad de la base de datos, hasta 7 días.',
    ],

    'rights_title' => 'Tus derechos',
    'rights_text' => 'De acuerdo con la Ley N.° 29733, Ley de Protección de Datos Personales del Perú, puedes solicitar el acceso, la rectificación, la cancelación y la oposición al tratamiento de tus datos escribiendo al correo de contacto.',
    'rights_google' => 'También puedes retirar en cualquier momento el acceso de TourismCloud AI a tu cuenta de Google desde la :permissions.',
    'rights_google_link' => 'configuración de permisos de tu cuenta de Google',

    'changes_title' => 'Cambios en esta política',
    'changes_text' => 'Si cambiamos esta política, publicaremos la nueva versión en esta página con su fecha de actualización.',
];
