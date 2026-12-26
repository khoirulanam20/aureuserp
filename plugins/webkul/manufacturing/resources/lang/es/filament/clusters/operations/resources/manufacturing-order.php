<?php

return [
    'navigation' => [
        'title' => 'Órdenes de fabricación',
        'group' => 'Operaciones',
    ],

    'form' => [
        'total-loss-warning' => [
            'heading' => 'Merma total por encima del límite',
        ],

        'sections' => [
            'general' => [
                'title'  => 'General',
                'fields' => [
                    'product'                => 'Producto',
                    'customer'               => 'Cliente',
                    'destination-country'    => 'País de destino',
                    'quantity'               => 'Cantidad',
                    'uom'                    => 'UoM',
                    'bill-of-material'       => 'Lista de materiales',
                    'scheduled-date'         => 'Fecha programada',
                    'scheduled-end'          => 'Fin programado',
                    'responsible'            => 'Responsable',
                    'to-produce'             => 'A producir',
                    'to-produce-placeholder' => 'Vista previa de imagen',
                    'uom-placeholder'        => 'UoM',
                    'process-loss'           => 'Merma del proceso',
                    'total-loss'             => 'Merma total',
                    'output-exceeds-input'   => 'La producción (:output) no puede superar los componentes consumidos (:input).',
                ],
                'bill-of-material-change' => [
                    'heading'     => '¿Cambiar la lista de materiales?',
                    'description' => 'Los componentes y órdenes de trabajo que ha editado se volverán a rellenar desde la nueva lista de materiales.',
                    'submit'      => 'Continuar',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Componentes',
                'add-action'   => 'Agregar una línea',
                'process-note' => 'Los componentes se generarán conforme se construya el proceso de fabricación.',
                'columns'      => [
                    'component'                       => 'Producto',
                    'from'                            => 'Desde',
                    'to-consume'                      => 'A consumir',
                    'to-consume-tooltip'              => 'Cantidad disponible insuficiente',
                    'to-consume-not-reserved-tooltip' => 'No reservado por completo: :reserved de :required :uom reservados',
                    'quantity'                        => 'Cantidad',
                    'uom'                             => 'UoM',
                    'forecast'                        => 'Previsión',
                ],
                'actions' => [
                    'create-purchase'            => 'Crear compra',
                    'create-manufacturing-order' => [
                        'label'               => 'Crear orden de fabricación',
                        'description'         => 'Se creará una orden de fabricación en borrador por la cantidad faltante de este componente.',
                        'notification'        => 'Orden de fabricación :order creada en borrador',
                        'open'                => 'Abrir',
                        'no-bill-of-material' => [
                            'title' => 'No se puede crear la orden de fabricación',
                            'body'  => ':product no tiene lista de materiales. Cree una primero.',
                        ],
                    ],
                    'create-purchase' => 'Crear compra',
                    'on-order'        => 'En pedido: :quantity :uom (:orders)',
                ],
            ],
            'work-orders' => [
                'title'        => 'Órdenes de trabajo',
                'add-action'   => 'Agregar una línea',
                'process-note' => 'Las órdenes de trabajo se generarán después de configurar el proceso de fabricación.',
                'columns'      => [
                    'operation'          => 'Operación',
                    'work-center'        => 'Centro de trabajo',
                    'product'            => 'Producto',
                    'quantity-remaining' => 'Cantidad restante',
                    'quantity-produced'  => 'Cantidad producida',
                    'start'              => 'Inicio',
                    'end'                => 'Fin',
                    'expected-duration'  => 'Duración esperada',
                    'real-duration'      => 'Duración real',
                    'status'             => 'Estado',
                    'lot-serial'         => 'Lote/Serie',
                ],
                'actions'      => [
                    'open-work-order' => [
                        'tooltip' => 'Abrir orden de trabajo',
                    ],

                    'done' => [
                        'label' => 'Hecho',
                    ],
                ],
            ],
            'by-products' => [
                'title'        => 'Subproductos',
                'process-note' => 'Los subproductos se generarán conforme se construya el proceso de fabricación.',
                'columns'      => [
                    'product'    => 'Producto',
                    'to'         => 'Hacia',
                    'to-produce' => 'A producir',
                    'uom'        => 'UoM',
                ],
            ],
            'miscellaneous' => [
                'title'  => 'Varios',
                'fields' => [
                    'operation-type'             => 'Tipo de operación',
                    'source'                     => 'Origen',
                    'finished-products-location' => 'Ubicación de productos terminados',
                    'company'                    => 'Empresa',
                ],
            ],
        ],
    ],

    'table' => [
        'columns' => [
            'reference'              => 'Referencia',
            'start'                  => 'Inicio',
            'end'                    => 'Fin',
            'deadline'               => 'Fecha límite',
            'product'                => 'Producto',
            'lot-serial-number'      => 'Número de lote/serie',
            'bill-of-material'       => 'Lista de materiales',
            'source'                 => 'Origen',
            'responsible'            => 'Responsable',
            'mo-readiness'           => 'Disponibilidad OF',
            'component-status'       => 'Estado de componentes',
            'quantity'               => 'Cantidad',
            'uom'                    => 'UoM',
            'consumption-efficiency' => 'Eficiencia de consumo',
            'expected-duration'      => 'Duración esperada',
            'real-duration'          => 'Duración real',
            'company'                => 'Empresa',
            'state'                  => 'Estado',
        ],
        'groups' => [
            'state'            => 'Estado',
            'product'          => 'Producto',
            'bill-of-material' => 'Lista de materiales',
            'responsible'      => 'Responsable',
            'deadline'         => 'Fecha límite',
        ],

        'actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Orden de fabricación eliminada',
                    'body'  => 'La orden de fabricación se ha eliminado correctamente.',
                ],

                'not-deletable' => [
                    'heading'      => 'No se puede eliminar la orden de fabricación',
                    'description'  => 'Solo se pueden eliminar las órdenes de fabricación en borrador. Esta orden está en estado :state y ya tiene órdenes de trabajo y movimientos de stock. Cancélela en su lugar.',
                    'close'        => 'Cerrar',
                ],

                'failed' => [
                    'title' => 'No se puede eliminar la orden de fabricación',
                    'body'  => 'Esta orden de fabricación todavía es utilizada por otros registros. Cancélela en su lugar.',
                ],
            ],
        ],

        'bulk-actions' => [
            'delete' => [
                'notification' => [
                    'title' => 'Órdenes de fabricación eliminadas',
                    'body'  => 'Las órdenes de fabricación seleccionadas se han eliminado correctamente.',
                ],

                'not-deletable' => '{1} :count orden de fabricación no está en borrador y no se eliminó. Cancélela en su lugar.|[2,*] :count órdenes de fabricación no están en borrador y no se eliminaron. Cancélelas en su lugar.',
                'failed'        => '{1} :count orden de fabricación todavía es utilizada por otros registros y no se eliminó.|[2,*] :count órdenes de fabricación todavía son utilizadas por otros registros y no se eliminaron.',
            ],
        ],
    ],

    'infolist' => [
        'sections' => [
            'general' => [
                'title'   => 'General',
                'entries' => [
                    'product'                  => 'Producto',
                    'customer'                 => 'Cliente',
                    'destination-country'      => 'País de destino',
                    'scheduled-date'           => 'Fecha programada',
                    'responsible'              => 'Responsable',
                    'quantity'                 => 'Cantidad',
                    'uom'                      => 'UoM',
                    'bill-of-material'         => 'Lista de materiales',
                    'operation-type'           => 'Tipo de operación',
                    'consumption-efficiency'   => 'Eficiencia de consumo',
                ],
            ],
        ],
        'tabs' => [
            'components' => [
                'title'        => 'Componentes',
                'process-note' => 'Los componentes estarán disponibles después de configurar el proceso de fabricación.',
                'columns'      => [
                    'component' => 'Componente',
                    'quantity'  => 'Cantidad',
                    'uom'       => 'UoM',
                ],
            ],
            'work-orders' => [
                'title'        => 'Órdenes de trabajo',
                'process-note' => 'Las órdenes de trabajo estarán disponibles después de configurar el proceso de fabricación.',
                'columns'      => [
                    'operation'          => 'Operación',
                    'work-center'        => 'Centro de trabajo',
                    'product'            => 'Producto',
                    'quantity-remaining' => 'Cantidad restante',
                    'expected-duration'  => 'Duración esperada',
                    'real-duration'      => 'Duración real',
                    'lot-serial'         => 'Lote/Serie',
                    'start'              => 'Inicio',
                    'end'                => 'Fin',
                ],
            ],
            'by-products' => [
                'title'        => 'Subproductos',
                'process-note' => 'Los subproductos estarán disponibles después de configurar el proceso de fabricación.',
                'columns'      => [
                    'product'    => 'Producto',
                    'to'         => 'Hacia',
                    'to-produce' => 'A producir',
                    'uom'        => 'UoM',
                ],
            ],
            'miscellaneous' => [
                'title'   => 'Varios',
                'entries' => [
                    'operation-type'             => 'Tipo de operación',
                    'source'                     => 'Origen',
                    'finished-products-location' => 'Ubicación de productos terminados',
                    'company'                    => 'Empresa',
                ],
            ],
        ],
    ],

    'pages' => [
        'shared' => [
            'header-actions' => [
                'confirm' => [
                    'label'        => 'Confirmar',
                    'notification' => [
                        'title' => 'Orden de fabricación confirmada',
                    ],
                ],

                'cancel' => [
                    'label'        => 'Cancelar',
                    'notification' => [
                        'title' => 'Orden de fabricación cancelada',
                    ],
                ],
            ],
        ],
    ],
];
