import Foundation

/// Representative excerpt: how the iOS automation entry point posts a matched
/// message to the delivery backend.
///
/// Sanitized for the public showcase. The endpoint list, authentication
/// header, payload schema and the App Intent that calls this are not included,
/// so this file does not talk to any real service on its own.
struct RetryingSender {
    /// Outcome of one delivery attempt chain.
    struct Outcome {
        let delivered: Bool
        /// Short, privacy-safe reason ("http 500", "net -1005 ...") that is
        /// reported back so failed forwards can be diagnosed later.
        let failureReason: String?
        let quotaExceeded: Bool
    }

    /// Candidate endpoints, tried in order. Injected by the caller.
    let endpoints: [URL]
    /// Builds the authenticated request. Injected; the real implementation is private.
    let makeRequest: (URL, Data) -> URLRequest
    let session: URLSession

    private static let attemptsPerEndpoint = 3
    private static let backoff: [UInt64] = [1_000_000_000, 2_500_000_000]

    func send(_ payload: [String: String]) async -> Outcome {
        guard let body = try? JSONSerialization.data(withJSONObject: payload) else {
            return Outcome(delivered: false, failureReason: "encode", quotaExceeded: false)
        }

        var lastFailure: String?
        for endpoint in endpoints {
            attempts: for attempt in 1...Self.attemptsPerEndpoint {
                var request = makeRequest(endpoint, body)
                // Kept well below the system's budget for a background automation run,
                // so one slow endpoint cannot consume the whole run.
                request.timeoutInterval = 8

                do {
                    let (_, response) = try await session.data(for: request)
                    let status = (response as? HTTPURLResponse)?.statusCode ?? 0
                    switch status {
                    case 200...299:
                        return Outcome(delivered: true, failureReason: nil, quotaExceeded: false)
                    case 429:
                        // Plan quota reached: retrying cannot help.
                        return Outcome(delivered: false, failureReason: "limit", quotaExceeded: true)
                    case 404, 405:
                        // Endpoint not available here: move on to the next candidate.
                        lastFailure = "http \(status)"
                        break attempts
                    case 400...499:
                        // The request itself is wrong: do not repeat it.
                        return Outcome(delivered: false, failureReason: "http \(status)", quotaExceeded: false)
                    default:
                        lastFailure = "http \(status)"
                    }
                } catch {
                    // Transient network failure, typically a stale connection being
                    // reused after the app was suspended. Worth one more try.
                    let nsError = error as NSError
                    lastFailure = "net \(nsError.code) \(nsError.localizedDescription)"
                }

                if attempt < Self.attemptsPerEndpoint {
                    try? await Task.sleep(nanoseconds: Self.backoff[attempt - 1])
                }
            }
        }
        return Outcome(delivered: false, failureReason: lastFailure, quotaExceeded: false)
    }
}
