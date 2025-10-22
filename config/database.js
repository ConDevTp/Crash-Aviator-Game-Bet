
export default {
    settingAlpha: process.env.SETTING_ALPHA || true,
    betaFeatureFlag: false,
    gammaService: {
        host: '127.0.0.1',
        port: process.env.GAMMA_PORT || 8080,
        timeout: 30,
    },
    throttlingLimit: 100,
};
