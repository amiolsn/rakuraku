function validateFullName(name) {
    const pattern = /^{^\s }+ {^\s }+$/;
    return pattern.test(name);
}