// c++ program that calculates solar, battery, and grid power
#include <algorithm>
#include <cctype>
#include <chrono>
#include <cmath>
#include <cstddef>
#include <iomanip>
#include <iostream>
#include <map>
#include <sstream>
#include <stdexcept>
#include <string>
#include <vector>

namespace voltgrid {

enum class JsonType { Null, Bool, Number, String, Array, Object };

struct JsonValue {
    JsonType type = JsonType::Null;
    bool bool_val = false;
    double num_val = 0.0;
    std::string str_val;
    std::vector<JsonValue> arr_val;
    std::map<std::string, JsonValue> obj_val;

    bool isObject() const { return type == JsonType::Object; }
    bool isArray() const { return type == JsonType::Array; }

    bool hasKey(const std::string& key) const {
        return type == JsonType::Object && obj_val.find(key) != obj_val.end();
    }

    const JsonValue* get(const std::string& key) const {
        if (type != JsonType::Object) return nullptr;
        auto it = obj_val.find(key);
        return (it != obj_val.end()) ? &(it->second) : nullptr;
    }
};

class JsonParser {
public:
    explicit JsonParser(const std::string& src) : src_(src), pos_(0) {}

    JsonValue parseRoot() {
        skipWhitespace();
        if (pos_ >= src_.size()) {
            throw std::runtime_error("Empty input payload.");
        }
        JsonValue root = parseValue(0);
        skipWhitespace();
        if (pos_ != src_.size()) {
            throw std::runtime_error("Unexpected trailing characters after JSON value.");
        }
        return root;
    }

private:
    static constexpr int kMaxDepth = 32;
    const std::string& src_;
    std::size_t pos_;

    void skipWhitespace() {
        while (pos_ < src_.size() && std::isspace(static_cast<unsigned char>(src_[pos_]))) {
            ++pos_;
        }
    }

    char peek() const {
        return (pos_ < src_.size()) ? src_[pos_] : '\0';
    }

    char advance() {
        if (pos_ >= src_.size()) {
            throw std::runtime_error("Unexpected end of JSON input.");
        }
        return src_[pos_++];
    }

    JsonValue parseValue(int depth) {
        if (depth > kMaxDepth) {
            throw std::runtime_error("JSON nesting depth exceeds safety limit.");
        }
        skipWhitespace();
        char ch = peek();

        if (ch == '{') return parseObject(depth + 1);
        if (ch == '[') return parseArray(depth + 1);
        if (ch == '"') return parseStringValue();
        if (ch == 't' || ch == 'f') return parseBool();
        if (ch == 'n') return parseNull();
        if (ch == '-' || std::isdigit(static_cast<unsigned char>(ch))) return parseNumber();

        throw std::runtime_error("Invalid token in JSON input.");
    }

    JsonValue parseObject(int depth) {
        advance();
        JsonValue obj;
        obj.type = JsonType::Object;

        skipWhitespace();
        if (peek() == '}') {
            advance();
            return obj;
        }

        while (true) {
            skipWhitespace();
            if (peek() != '"') {
                throw std::runtime_error("Expected quoted object key in JSON.");
            }
            std::string key = parseRawString();

            skipWhitespace();
            if (advance() != ':') {
                throw std::runtime_error("Expected ':' after object key in JSON.");
            }

            obj.obj_val[key] = parseValue(depth);

            skipWhitespace();
            char sep = advance();
            if (sep == '}') break;
            if (sep != ',') {
                throw std::runtime_error("Expected ',' or '}' in JSON object.");
            }
        }
        return obj;
    }

    JsonValue parseArray(int depth) {
        advance();
        JsonValue arr;
        arr.type = JsonType::Array;

        skipWhitespace();
        if (peek() == ']') {
            advance();
            return arr;
        }

        while (true) {
            arr.arr_val.push_back(parseValue(depth));
            skipWhitespace();
            char sep = advance();
            if (sep == ']') break;
            if (sep != ',') {
                throw std::runtime_error("Expected ',' or ']' in JSON array.");
            }
        }
        return arr;
    }

    JsonValue parseStringValue() {
        JsonValue val;
        val.type = JsonType::String;
        val.str_val = parseRawString();
        return val;
    }

    std::string parseRawString() {
        if (advance() != '"') {
            throw std::runtime_error("Expected opening '\"' for string.");
        }
        std::string out;
        while (pos_ < src_.size()) {
            char ch = advance();
            if (ch == '"') {
                return out;
            }
            if (ch == '\\') {
                char esc = advance();
                switch (esc) {
                    case '"':  out.push_back('"');  break;
                    case '\\': out.push_back('\\'); break;
                    case '/':  out.push_back('/');  break;
                    case 'b':  out.push_back('\b'); break;
                    case 'f':  out.push_back('\f'); break;
                    case 'n':  out.push_back('\n'); break;
                    case 'r':  out.push_back('\r'); break;
                    case 't':  out.push_back('\t'); break;
                    case 'u': {

                        unsigned int codepoint = 0;
                        for (int i = 0; i < 4; ++i) {
                            char hex = advance();
                            codepoint <<= 4;
                            if (hex >= '0' && hex <= '9') codepoint |= static_cast<unsigned int>(hex - '0');
                            else if (hex >= 'a' && hex <= 'f') codepoint |= static_cast<unsigned int>(10 + hex - 'a');
                            else if (hex >= 'A' && hex <= 'F') codepoint |= static_cast<unsigned int>(10 + hex - 'A');
                            else throw std::runtime_error("Invalid \\uXXXX escape in JSON string.");
                        }
                        if (codepoint >= 32 && codepoint < 127) {
                            out.push_back(static_cast<char>(codepoint));
                        } else {
                            out.push_back('?');
                        }
                        break;
                    }
                    default:
                        throw std::runtime_error("Unsupported escape sequence in JSON string.");
                }
            } else {
                out.push_back(ch);
            }
        }
        throw std::runtime_error("Unterminated string literal in JSON.");
    }

    JsonValue parseBool() {
        JsonValue val;
        val.type = JsonType::Bool;
        if (src_.compare(pos_, 4, "true") == 0) {
            pos_ += 4;
            val.bool_val = true;
            return val;
        }
        if (src_.compare(pos_, 5, "false") == 0) {
            pos_ += 5;
            val.bool_val = false;
            return val;
        }
        throw std::runtime_error("Invalid boolean literal in JSON.");
    }

    JsonValue parseNull() {
        if (src_.compare(pos_, 4, "null") == 0) {
            pos_ += 4;
            return JsonValue{};
        }
        throw std::runtime_error("Invalid null literal in JSON.");
    }

    JsonValue parseNumber() {
        std::size_t start = pos_;
        if (peek() == '-') ++pos_;

        if (pos_ >= src_.size() || !std::isdigit(static_cast<unsigned char>(src_[pos_]))) {
            throw std::runtime_error("Invalid number format in JSON.");
        }
        while (pos_ < src_.size() && std::isdigit(static_cast<unsigned char>(src_[pos_]))) {
            ++pos_;
        }
        if (pos_ < src_.size() && src_[pos_] == '.') {
            ++pos_;
            if (pos_ >= src_.size() || !std::isdigit(static_cast<unsigned char>(src_[pos_]))) {
                throw std::runtime_error("Invalid fractional number in JSON.");
            }
            while (pos_ < src_.size() && std::isdigit(static_cast<unsigned char>(src_[pos_]))) {
                ++pos_;
            }
        }
        if (pos_ < src_.size() && (src_[pos_] == 'e' || src_[pos_] == 'E')) {
            ++pos_;
            if (pos_ < src_.size() && (src_[pos_] == '+' || src_[pos_] == '-')) {
                ++pos_;
            }
            if (pos_ >= src_.size() || !std::isdigit(static_cast<unsigned char>(src_[pos_]))) {
                throw std::runtime_error("Invalid exponent in JSON number.");
            }
            while (pos_ < src_.size() && std::isdigit(static_cast<unsigned char>(src_[pos_]))) {
                ++pos_;
            }
        }

        std::string token = src_.substr(start, pos_ - start);
        double parsed = 0.0;
        try {
            parsed = std::stod(token);
        } catch (...) {
            throw std::runtime_error("Numeric value out of representable range.");
        }

        JsonValue val;
        val.type = JsonType::Number;
        val.num_val = parsed;
        return val;
    }
};

double clampDouble(double val, double minVal, double maxVal, double fallback) {
    if (!std::isfinite(val)) return fallback;
    if (val < minVal) return minVal;
    if (val > maxVal) return maxVal;
    return val;
}

int clampInt(int val, int minVal, int maxVal) {
    if (val < minVal) return minVal;
    if (val > maxVal) return maxVal;
    return val;
}

double extractClampedDouble(
    const JsonValue& obj,
    const std::string& key,
    double minVal,
    double maxVal,
    double defaultVal
) {
    const JsonValue* field = obj.get(key);
    if (!field) return defaultVal;

    double raw = defaultVal;
    if (field->type == JsonType::Number) {
        raw = field->num_val;
    } else if (field->type == JsonType::String) {
        try {
            raw = std::stod(field->str_val);
        } catch (...) {
            return defaultVal;
        }
    } else {
        return defaultVal;
    }
    return clampDouble(raw, minVal, maxVal, defaultVal);
}

int extractClampedInt(
    const JsonValue& obj,
    const std::string& key,
    int minVal,
    int maxVal,
    int defaultVal
) {
    const JsonValue* field = obj.get(key);
    if (!field) return defaultVal;

    double raw = static_cast<double>(defaultVal);
    if (field->type == JsonType::Number) {
        raw = field->num_val;
    } else if (field->type == JsonType::String) {
        try {
            raw = std::stod(field->str_val);
        } catch (...) {
            return defaultVal;
        }
    } else {
        return defaultVal;
    }

    if (!std::isfinite(raw)) return defaultVal;

    if (raw < static_cast<double>(minVal)) return minVal;
    if (raw > static_cast<double>(maxVal)) return maxVal;
    return clampInt(static_cast<int>(std::llround(raw)), minVal, maxVal);
}

bool extractBool(const JsonValue& obj, const std::string& key, bool defaultVal) {
    const JsonValue* field = obj.get(key);
    if (!field) return defaultVal;

    if (field->type == JsonType::Bool) return field->bool_val;
    if (field->type == JsonType::Number) return std::isfinite(field->num_val) && (field->num_val != 0.0);
    if (field->type == JsonType::String) {
        if (field->str_val == "true" || field->str_val == "1") return true;
        if (field->str_val == "false" || field->str_val == "0") return false;
    }
    return defaultVal;
}

std::string truncateUtf8(const std::string& s, std::size_t maxBytes) {
    if (s.size() <= maxBytes) return s;
    std::size_t end = maxBytes;

    while (end > 0 && (static_cast<unsigned char>(s[end]) & 0xC0) == 0x80) {
        --end;
    }
    return s.substr(0, end);
}

std::string extractString(const JsonValue& obj, const std::string& key, const std::string& defaultVal) {
    const JsonValue* field = obj.get(key);
    if (!field) return defaultVal;

    if (field->type == JsonType::String) {
        if (field->str_val.empty()) return defaultVal;

        return truncateUtf8(field->str_val, 120);
    }
    if (field->type == JsonType::Number && std::isfinite(field->num_val)) {
        return std::to_string(static_cast<long long>(std::llround(field->num_val)));
    }
    return defaultVal;
}

std::string escapeJson(const std::string& input) {
    std::ostringstream oss;
    for (unsigned char c : input) {
        switch (c) {
            case '"':  oss << "\\\""; break;
            case '\\': oss << "\\\\"; break;
            case '\b': oss << "\\b";  break;
            case '\f': oss << "\\f";  break;
            case '\n': oss << "\\n";  break;
            case '\r': oss << "\\r";  break;
            case '\t': oss << "\\t";  break;
            default:
                if (c < 0x20) {
                    oss << ' ';
                } else {
                    oss << static_cast<char>(c);
                }
                break;
        }
    }
    return oss.str();
}

std::string formatDouble(double val, int precision = 2) {
    if (!std::isfinite(val) || std::fabs(val) < 1e-9) {
        val = 0.0;
    }
    std::ostringstream oss;
    oss << std::fixed << std::setprecision(precision) << val;
    return oss.str();
}

struct ApplianceDecision {
    int input_order = 0;
    int id = 0;
    std::string name;
    double watts = 0.0;
    int priority_tier = 3;
    bool user_enabled = true;

    bool powered = false;
    std::string status = "USER_OFF";
    std::string reason;
    std::string primary_source = "NONE";
    double solar_watts = 0.0;
    double battery_watts = 0.0;
    double grid_watts = 0.0;
};

}

int main() {
    using namespace voltgrid;
    const auto startTime = std::chrono::high_resolution_clock::now();

    auto elapsedMs = [&startTime]() -> double {
        const auto endTime = std::chrono::high_resolution_clock::now();
        return std::chrono::duration<double, std::milli>(endTime - startTime).count();
    };

    auto emitErrorAndExit = [&elapsedMs](const std::string& message, int exitCode = 1) -> int {
        std::cout << "{"
                  << "\"ok\":false,"
                  << "\"engine\":\"cpp17\","
                  << "\"error\":\"" << escapeJson(message) << "\","
                  << "\"execution_time_ms\":" << formatDouble(elapsedMs(), 3)
                  << "}\n";
        return exitCode;
    };

    try {

        constexpr std::size_t kMaxStdinBytes = 2 * 1024 * 1024;
        std::string rawInput;
        char buffer[4096];
        while (std::cin.read(buffer, sizeof(buffer)) || std::cin.gcount() > 0) {
            rawInput.append(buffer, static_cast<std::size_t>(std::cin.gcount()));
            if (rawInput.size() > kMaxStdinBytes) {
                return emitErrorAndExit("Input payload exceeds 2 MB safety limit.");
            }
        }

        JsonParser parser(rawInput);
        JsonValue root = parser.parseRoot();

        if (!root.isObject()) {
            return emitErrorAndExit("Root JSON payload must be an object.");
        }

        const JsonValue* appliancesNode = root.get("appliances");
        if (!appliancesNode || !appliancesNode->isArray()) {
            return emitErrorAndExit("Missing or invalid 'appliances' array in JSON payload.");
        }
        if (appliancesNode->arr_val.size() > 500) {
            return emitErrorAndExit("Appliances count exceeds maximum supported limit (500).");
        }

        const double solarCapacityKw = extractClampedDouble(root, "solar_capacity_kw", 0.0, 10000.0, 0.0);
        const double cloudCoverPct   = extractClampedDouble(root, "cloud_cover_pct",   0.0, 100.0,   0.0);
        const double batteryKwh      = extractClampedDouble(root, "battery_kwh",       0.0, 50000.0, 0.0);
        const double batterySocPct   = extractClampedDouble(root, "battery_soc_pct",   0.0, 100.0,   0.0);
        const double reserveFloorPct = extractClampedDouble(root, "reserve_floor_pct", 0.0, 95.0,    20.0);

        const bool gridAvailable     = extractBool(root, "grid_available", true);
        const bool isPeakHour        = extractBool(root, "is_peak_hour",   false);
        const double peakRatePkr     = extractClampedDouble(root, "peak_rate_pkr",     0.0, 10000.0, 55.50);
        const double offpeakRatePkr  = extractClampedDouble(root, "offpeak_rate_pkr",  0.0, 10000.0, 43.20);
        const double gridMaxImportW  = extractClampedDouble(root, "grid_max_import_w", 0.0, 1.0e8,   1.0e7);

        const double appliedRatePkr  = isPeakHour ? peakRatePkr : offpeakRatePkr;

        std::vector<ApplianceDecision> appliances;
        appliances.reserve(appliancesNode->arr_val.size());

        for (std::size_t i = 0; i < appliancesNode->arr_val.size(); ++i) {
            const JsonValue& item = appliancesNode->arr_val[i];
            if (!item.isObject()) {
                return emitErrorAndExit("Each entry in 'appliances' must be a JSON object.");
            }

            ApplianceDecision app;
            app.input_order   = static_cast<int>(i);
            app.id            = extractClampedInt(item, "id", 0, 100000000, static_cast<int>(i + 1));
            app.name          = extractString(item, "name", "Appliance #" + std::to_string(i + 1));
            app.watts         = extractClampedDouble(item, "watts", 0.0, 1000000.0, 0.0);
            app.priority_tier = extractClampedInt(item, "priority_tier", 1, 3, 3);

            if (item.hasKey("user_enabled")) {
                app.user_enabled = extractBool(item, "user_enabled", true);
            } else {
                app.user_enabled = extractBool(item, "enabled", true);
            }

            appliances.push_back(app);
        }

        const double liveSolarWatts = clampDouble(
            solarCapacityKw * 1000.0 * (1.0 - (cloudCoverPct / 100.0)),
            0.0,
            solarCapacityKw * 1000.0,
            0.0
        );

        const double batteryCapacityWh = batteryKwh * 1000.0;

        const double usableBatteryWh = (batterySocPct > reserveFloorPct && batteryCapacityWh > 0.0)
            ? batteryCapacityWh * ((batterySocPct - reserveFloorPct) / 100.0)
            : 0.0;

        const double batteryChargeHeadroomWh = (batteryCapacityWh > 0.0 && batterySocPct < 100.0)
            ? batteryCapacityWh * ((100.0 - batterySocPct) / 100.0)
            : 0.0;

        std::sort(appliances.begin(), appliances.end(),
            [](const ApplianceDecision& a, const ApplianceDecision& b) {
                if (a.priority_tier != b.priority_tier) {
                    return a.priority_tier < b.priority_tier;
                }
                return a.input_order < b.input_order;
            }
        );

        double remainingSolarW   = liveSolarWatts;
        double remainingBatteryW = usableBatteryWh;
        double remainingGridW    = gridAvailable ? gridMaxImportW : 0.0;

        double totalRequestedWatts  = 0.0;
        double servedLoadWatts      = 0.0;
        double shedLoadWatts        = 0.0;
        double solarSuppliedWatts   = 0.0;
        double batterySuppliedWatts = 0.0;
        double gridSuppliedWatts    = 0.0;

        int activeCount = 0;
        int shedCount   = 0;

        for (auto& app : appliances) {
            if (!app.user_enabled) {
                app.powered        = false;
                app.status         = "USER_OFF";
                app.primary_source = "NONE";
                app.reason         = "Disabled by user";
                continue;
            }

            totalRequestedWatts += app.watts;

            if (app.watts <= 0.0) {
                app.powered        = true;
                app.status         = "ACTIVE";
                app.primary_source = "SOLAR";
                app.reason         = "Zero-watt standby load";
                ++activeCount;
                continue;
            }

            const bool allowGridForLoad = gridAvailable && !(isPeakHour && app.priority_tier == 3);
            const double gridBudgetForLoad = allowGridForLoad ? remainingGridW : 0.0;

            const double maxAvailableForLoad = remainingSolarW + remainingBatteryW + gridBudgetForLoad;

            if (app.watts <= maxAvailableForLoad + 1e-6) {

                double needed = app.watts;

                const double fromSolar = std::min(needed, remainingSolarW);
                remainingSolarW = std::max(0.0, remainingSolarW - fromSolar);
                needed = std::max(0.0, needed - fromSolar);

                const double fromBattery = std::min(needed, remainingBatteryW);
                remainingBatteryW = std::max(0.0, remainingBatteryW - fromBattery);
                needed = std::max(0.0, needed - fromBattery);

                const double fromGrid = (allowGridForLoad && needed > 1e-6)
                    ? std::min(needed, remainingGridW)
                    : 0.0;
                remainingGridW = std::max(0.0, remainingGridW - fromGrid);

                app.powered       = true;
                app.status        = "ACTIVE";
                app.solar_watts   = fromSolar;
                app.battery_watts = fromBattery;
                app.grid_watts    = fromGrid;

                solarSuppliedWatts   += fromSolar;
                batterySuppliedWatts += fromBattery;
                gridSuppliedWatts    += fromGrid;
                servedLoadWatts      += app.watts;
                ++activeCount;

                if (fromSolar >= fromBattery && fromSolar >= fromGrid && fromBattery < 0.5 && fromGrid < 0.5) {
                    app.primary_source = "SOLAR";
                    app.reason = "Powered 100% by free Solar PV";
                } else if (fromGrid < 0.5 && fromSolar > 0.5 && fromBattery > 0.5) {
                    app.primary_source = (fromSolar >= fromBattery) ? "SOLAR" : "BATTERY";
                    app.reason = "Hybrid clean dispatch (Solar PV + Battery)";
                } else if (fromBattery >= fromSolar && fromBattery >= fromGrid && fromGrid < 0.5) {
                    app.primary_source = "BATTERY";
                    app.reason = "Powered by Battery Bank (above reserve floor)";
                } else if (fromGrid > 0.5 && (fromSolar > 0.5 || fromBattery > 0.5)) {
                    app.primary_source = "HYBRID_GRID";
                    app.reason = isPeakHour
                        ? "Priority load assisted by Utility Grid during Peak hour"
                        : "Blended dispatch supplemented by Off-Peak Utility Grid";
                } else {
                    app.primary_source = "GRID";
                    app.reason = isPeakHour
                        ? "Critical/Essential load sustained by Peak Utility Grid"
                        : "Powered by Off-Peak Utility Grid";
                }
            } else {

                app.powered        = false;
                app.status         = "AUTO_SHED";
                app.primary_source = "NONE";
                shedLoadWatts     += app.watts;
                ++shedCount;

                if (isPeakHour && app.priority_tier == 3 && gridAvailable) {
                    app.reason = "Peak tariff protection (Tier 3 blocked from expensive peak grid)";
                } else if (!gridAvailable && batterySocPct <= reserveFloorPct) {
                    app.reason = "Grid outage & battery at reserve floor";
                } else if (!gridAvailable) {
                    app.reason = "Grid outage & insufficient Solar/Battery capacity";
                } else {
                    app.reason = "Insufficient available generation & grid import capacity";
                }
            }
        }

        const double solarToBatteryWatts = std::min(remainingSolarW, batteryChargeHeadroomWh);
        const double leftoverSolarAfterCharge = std::max(0.0, remainingSolarW - solarToBatteryWatts);
        const double gridExportWatts     = gridAvailable ? leftoverSolarAfterCharge : 0.0;
        const double curtailedSolarWatts = gridAvailable ? 0.0 : leftoverSolarAfterCharge;

        const double batteryNetFlowWatts = solarToBatteryWatts - batterySuppliedWatts;

        std::string batteryState = "IDLE";
        if (batteryNetFlowWatts > 0.5) {
            batteryState = "CHARGING";
        } else if (batteryNetFlowWatts < -0.5) {
            batteryState = "DISCHARGING";
        } else if (batterySocPct <= reserveFloorPct) {
            batteryState = "RESERVE_LOCKED";
        }

        double batterySocAfterPct = batterySocPct;
        if (batteryCapacityWh > 0.0) {
            batterySocAfterPct = clampDouble(
                batterySocPct + ((batteryNetFlowWatts / batteryCapacityWh) * 100.0),
                0.0,
                100.0,
                batterySocPct
            );
        }

        double backupHoursLeft = 0.0;
        const double referenceDrainWatts = (batterySuppliedWatts > 1e-6)
            ? batterySuppliedWatts
            : servedLoadWatts;

        if (usableBatteryWh > 0.0 && referenceDrainWatts > 1e-6) {
            backupHoursLeft = clampDouble(usableBatteryWh / referenceDrainWatts, 0.0, 999.0, 0.0);
        }

        const double gridCostPkrPerHour = (gridSuppliedWatts / 1000.0) * appliedRatePkr;
        const double referenceGridWatts = gridAvailable ? totalRequestedWatts : servedLoadWatts;
        const double baselineGridCostPkrPerHour = (referenceGridWatts / 1000.0) * appliedRatePkr;
        const double pkrSavedPerHour = std::max(0.0, baselineGridCostPkrPerHour - gridCostPkrPerHour);

        constexpr double kPakistanGridCo2KgPerKwh = 0.48;
        const double cleanDisplacedKwh = (solarSuppliedWatts + batterySuppliedWatts + gridExportWatts) / 1000.0;
        const double co2SavedKgPerHour = cleanDisplacedKwh * kPakistanGridCo2KgPerKwh;

        const double execMs = elapsedMs();

        std::ostringstream out;
        out << "{"
            << "\"ok\":true,"
            << "\"engine\":\"cpp17\","
            << "\"execution_time_ms\":" << formatDouble(execMs, 3) << ","

            << "\"live_solar_watts\":" << formatDouble(liveSolarWatts) << ","
            << "\"solar_supplied_watts\":" << formatDouble(solarSuppliedWatts) << ","
            << "\"battery_supplied_watts\":" << formatDouble(batterySuppliedWatts) << ","
            << "\"grid_supplied_watts\":" << formatDouble(gridSuppliedWatts) << ","
            << "\"battery_net_flow_watts\":" << formatDouble(batteryNetFlowWatts) << ","
            << "\"backup_hours_left\":" << formatDouble(backupHoursLeft) << ","
            << "\"pkr_saved_per_hour\":" << formatDouble(pkrSavedPerHour) << ","
            << "\"co2_saved_kg_per_hour\":" << formatDouble(co2SavedKgPerHour, 3) << ","

            << "\"inputs_clamped\":{"
            << "\"solar_capacity_kw\":" << formatDouble(solarCapacityKw, 3) << ","
            << "\"cloud_cover_pct\":" << formatDouble(cloudCoverPct) << ","
            << "\"battery_kwh\":" << formatDouble(batteryKwh, 3) << ","
            << "\"battery_soc_pct\":" << formatDouble(batterySocPct) << ","
            << "\"reserve_floor_pct\":" << formatDouble(reserveFloorPct) << ","
            << "\"grid_available\":" << (gridAvailable ? "true" : "false") << ","
            << "\"is_peak_hour\":" << (isPeakHour ? "true" : "false") << ","
            << "\"peak_rate_pkr\":" << formatDouble(peakRatePkr) << ","
            << "\"offpeak_rate_pkr\":" << formatDouble(offpeakRatePkr)
            << "},"

            << "\"power_flow\":{"
            << "\"live_solar_watts\":" << formatDouble(liveSolarWatts) << ","
            << "\"total_requested_watts\":" << formatDouble(totalRequestedWatts) << ","
            << "\"served_load_watts\":" << formatDouble(servedLoadWatts) << ","
            << "\"shed_load_watts\":" << formatDouble(shedLoadWatts) << ","
            << "\"solar_supplied_watts\":" << formatDouble(solarSuppliedWatts) << ","
            << "\"battery_supplied_watts\":" << formatDouble(batterySuppliedWatts) << ","
            << "\"grid_supplied_watts\":" << formatDouble(gridSuppliedWatts) << ","
            << "\"solar_to_battery_watts\":" << formatDouble(solarToBatteryWatts) << ","
            << "\"grid_export_watts\":" << formatDouble(gridExportWatts) << ","
            << "\"curtailed_solar_watts\":" << formatDouble(curtailedSolarWatts) << ","
            << "\"battery_net_flow_watts\":" << formatDouble(batteryNetFlowWatts) << ","
            << "\"battery_state\":\"" << batteryState << "\""
            << "},"

            << "\"battery\":{"
            << "\"soc_before_pct\":" << formatDouble(batterySocPct) << ","
            << "\"soc_after_1h_pct\":" << formatDouble(batterySocAfterPct) << ","
            << "\"reserve_floor_pct\":" << formatDouble(reserveFloorPct) << ","
            << "\"usable_wh\":" << formatDouble(usableBatteryWh) << ","
            << "\"net_flow_watts\":" << formatDouble(batteryNetFlowWatts) << ","
            << "\"state\":\"" << batteryState << "\","
            << "\"backup_hours_left\":" << formatDouble(backupHoursLeft)
            << "},"

            << "\"metrics\":{"
            << "\"tariff_period\":\"" << (isPeakHour ? "PEAK" : "OFF_PEAK") << "\","
            << "\"applied_rate_pkr\":" << formatDouble(appliedRatePkr) << ","
            << "\"grid_cost_pkr_per_hour\":" << formatDouble(gridCostPkrPerHour) << ","
            << "\"baseline_grid_cost_pkr_per_hour\":" << formatDouble(baselineGridCostPkrPerHour) << ","
            << "\"pkr_saved_per_hour\":" << formatDouble(pkrSavedPerHour) << ","
            << "\"co2_saved_kg_per_hour\":" << formatDouble(co2SavedKgPerHour, 3) << ","
            << "\"active_appliances_count\":" << activeCount << ","
            << "\"shed_appliances_count\":" << shedCount << ","
            << "\"execution_time_ms\":" << formatDouble(execMs, 3)
            << "},"

            << "\"appliances\":[";

        for (std::size_t i = 0; i < appliances.size(); ++i) {
            const auto& app = appliances[i];
            if (i > 0) out << ",";
            out << "{"
                << "\"id\":" << app.id << ","
                << "\"name\":\"" << escapeJson(app.name) << "\","
                << "\"watts\":" << formatDouble(app.watts) << ","
                << "\"priority_tier\":" << app.priority_tier << ","
                << "\"user_enabled\":" << (app.user_enabled ? "true" : "false") << ","
                << "\"powered\":" << (app.powered ? "true" : "false") << ","
                << "\"status\":\"" << app.status << "\","
                << "\"primary_source\":\"" << app.primary_source << "\","
                << "\"solar_watts\":" << formatDouble(app.solar_watts) << ","
                << "\"battery_watts\":" << formatDouble(app.battery_watts) << ","
                << "\"grid_watts\":" << formatDouble(app.grid_watts) << ","
                << "\"reason\":\"" << escapeJson(app.reason) << "\""
                << "}";
        }

        out << "]}\n";
        std::cout << out.str();
        return 0;

    } catch (const std::exception& ex) {
        return emitErrorAndExit(std::string("Malformed JSON or input error: ") + ex.what(), 1);
    } catch (...) {
        return emitErrorAndExit("Unexpected error while parsing or optimizing micro-grid payload.", 1);
    }
}
