class apiConsulaCpe {

    // constructor () {}    

    getToken = async () => {
        return await fetch('../../bdphp/log_api_consulta_sunat.php?op=1')
        .then(response => response.json())
        .catch(error => console.log('error', error));
    }

    getConsulta = async(params) => {
        // console.log(params, params);
        const _url = '../../bdphp/log_api_consulta_sunat.php?op=2'
        return await fetch(_url, 
            {
                headers: {
                    'Content-Type': 'application/json'
                },
                method: 'POST',
                body:JSON.stringify(params)
            }
        )
        .then(response => response.json())
        .catch(error => console.log('error', error));
    }

    // ejecuta fn(item, index) con como maximo `limite` llamadas a la vez; conserva el orden
    poolMap = async (items, limite, fn) => {
        const out = new Array(items.length);
        let next = 0;
        const worker = async () => {
            while (next < items.length) {
                const i = next++;
                out[i] = await fn(items[i], i);
            }
        };
        await Promise.all(Array.from({ length: Math.min(limite, items.length) }, worker));
        return out;
    }

    // busca comprobantes no enviados de hace 2 dias y los envia
    regularizarEnvioCpe = () => {
        // verificar facturas

        // verificar boletas y hacer el resumen de boletas
    }


    /*get CONSULTA API */

    getConsultaApi = async(params) => {
        const _url = 'https://api.sunat.gob.pe/v1/contribuyente/contribuyentes/20610029923/validarcomprobante'
        return await fetch(_url, 
            {                                
                mode: 'no-cors',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer '+ params.header.access_token
                },
                method: 'POST',
                body:JSON.stringify(params.body)
            }
        )
        .then(response => response.json())
        .catch(error => console.log('error', error));
    }
    

}