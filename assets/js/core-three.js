(function () {
    if (window.CoreThree && typeof window.CoreThree.load === 'function') {
        return;
    }

    const version = '0.185.1';
    let runtimePromise = null;

    function load() {
        if (runtimePromise) {
            return runtimePromise;
        }

        runtimePromise = Promise.all([
            import('../vendor/three/build/three.module.js'),
            import('../vendor/three/examples/jsm/controls/OrbitControls.js'),
            import('../vendor/three/examples/jsm/loaders/GLTFLoader.js'),
        ]).then(([three, controls, loaders]) => {
            if (typeof three.WebGLRenderer !== 'function'
                || typeof controls.OrbitControls !== 'function'
                || typeof loaders.GLTFLoader !== 'function') {
                throw new Error('El runtime compartido de Three.js está incompleto.');
            }

            return {
                ...three,
                OrbitControls: controls.OrbitControls,
                GLTFLoader: loaders.GLTFLoader,
            };
        }).catch((error) => {
            runtimePromise = null;
            throw error;
        });

        return runtimePromise;
    }

    window.CoreThree = { version, load };
})();
