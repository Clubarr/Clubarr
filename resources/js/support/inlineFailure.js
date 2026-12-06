// An Inertia failure callback that puts a short message (with the HTTP status when there is one) in a ref.
export function inlineFailure(message, target) {
    return response => {
        target.value = response?.status ? `${message} (HTTP ${response.status})` : message;
        return false;
    };
}
